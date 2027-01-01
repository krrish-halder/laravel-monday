<?php

namespace KrrishHalder\LaravelMonday;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Resources\Boards;
use KrrishHalder\LaravelMonday\Resources\Columns;
use KrrishHalder\LaravelMonday\Resources\Files;
use KrrishHalder\LaravelMonday\Resources\Groups;
use KrrishHalder\LaravelMonday\Resources\Items;
use KrrishHalder\LaravelMonday\Resources\Teams;
use KrrishHalder\LaravelMonday\Resources\Updates;
use KrrishHalder\LaravelMonday\Resources\Users;
use KrrishHalder\LaravelMonday\Resources\Webhooks;
use Throwable;

class MondayClient
{
    public function __construct(
        protected ?string $token,
        protected string $apiVersion,
        protected string $url = 'https://api.monday.com/v2',
        protected int $timeout = 30,
        protected int $retryTimes = 3,
        protected int $maxRetryWait = 60,
        protected int $uploadTimeout = 120,
    ) {}

    /**
     * @param  array<string, mixed>  $config  The monday config.
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            token: $config['token'] ?? null,
            apiVersion: (string) $config['api_version'],
            url: (string) $config['url'],
            timeout: (int) $config['timeout'],
            retryTimes: (int) ($config['retry']['times'] ?? 3),
            maxRetryWait: (int) ($config['retry']['max_wait'] ?? 60),
            uploadTimeout: (int) ($config['upload_timeout'] ?? 120),
        );
    }

    /**
     * A copy of the client that sends another token, such as an OAuth token
     * for another monday.com account.
     */
    public function withToken(string $token): static
    {
        $client = clone $this;
        $client->token = $token;

        return $client;
    }

    /**
     * A copy of the client pinned to another API version, such as a release
     * candidate you want to try.
     */
    public function withApiVersion(string $apiVersion): static
    {
        $client = clone $this;
        $client->apiVersion = $apiVersion;

        return $client;
    }

    public function boards(): Boards
    {
        return new Boards($this);
    }

    public function items(): Items
    {
        return new Items($this);
    }

    public function updates(): Updates
    {
        return new Updates($this);
    }

    public function files(): Files
    {
        return new Files($this);
    }

    public function webhooks(): Webhooks
    {
        return new Webhooks($this);
    }

    public function users(): Users
    {
        return new Users($this);
    }

    public function teams(): Teams
    {
        return new Teams($this);
    }

    public function groups(): Groups
    {
        return new Groups($this);
    }

    public function columns(): Columns
    {
        return new Columns($this);
    }

    /**
     * Run a GraphQL query or mutation and return its data.
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     *
     * @throws MondayException When monday.com returns errors or the request fails.
     */
    public function query(string $query, array $variables = []): array
    {
        return $this->data(
            $this->request($this->timeout)
                ->asJson()
                ->post($this->url, $variables === []
                    ? ['query' => $query]
                    : ['query' => $query, 'variables' => $variables]),
        );
    }

    /**
     * Run a mutation that uploads a file, such as add_file_to_column, and
     * return its data. The mutation gets the file as the $file variable.
     *
     * @param  array<string, mixed>  $variables  The other variables.
     * @param  resource|string  $file  An open stream or the file's contents.
     * @param  string  $name  The file name monday.com shows.
     * @return array<string, mixed>
     *
     * @throws MondayException When monday.com returns errors or the request fails.
     */
    public function upload(string $query, array $variables, mixed $file, string $name): array
    {
        // monday.com's documented format: the map points the $file variable at the file part.
        return $this->data(
            $this->request($this->uploadTimeout)
                ->attach('file', $file, $name)
                ->post(rtrim($this->url, '/').'/file', [
                    'query' => $query,
                    'variables' => json_encode((object) $variables, JSON_THROW_ON_ERROR),
                    'map' => json_encode(['file' => 'variables.file'], JSON_THROW_ON_ERROR),
                ]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function data(Response $response): array
    {
        // monday.com answers most errors with HTTP 200 and an errors array.
        if ($response->failed() || ! is_array($response->json()) || filled($response->json('errors'))) {
            throw MondayException::fromResponse($response);
        }

        return $response->json('data') ?? [];
    }

    protected function request(int $timeout): PendingRequest
    {
        if (blank($this->token)) {
            throw MondayException::missingToken();
        }

        return Http::withHeaders([
            'Authorization' => $this->token,
            'API-Version' => $this->apiVersion,
        ])
            ->acceptJson()
            ->timeout($timeout)
            ->retry(
                $this->retryTimes + 1,
                fn (int $attempt, Throwable $e) => $this->retryAfter($e) * 1000,
                fn (Throwable $e) => $this->shouldRetry($e),
                throw: false,
            );
    }

    /**
     * Only rate-limited requests are retried. A mutation that timed out may
     * still have run, so retrying it could create the same item twice.
     */
    protected function shouldRetry(Throwable $e): bool
    {
        if (! $e instanceof RequestException || $e->response->status() !== 429) {
            return false;
        }

        // The daily limit only resets at midnight UTC.
        if ($e->response->json('errors.0.extensions.code') === 'DAILY_LIMIT_EXCEEDED') {
            return false;
        }

        return $this->retryAfter($e) <= $this->maxRetryWait;
    }

    /**
     * How many seconds monday.com asks us to wait before retrying.
     */
    protected function retryAfter(Throwable $e): int
    {
        if (! $e instanceof RequestException) {
            return 0;
        }

        $seconds = $e->response->header('Retry-After');

        if (! is_numeric($seconds)) {
            $seconds = $e->response->json('errors.0.extensions.retry_in_seconds');
        }

        return is_numeric($seconds) ? (int) ceil((float) $seconds) : 1;
    }
}
