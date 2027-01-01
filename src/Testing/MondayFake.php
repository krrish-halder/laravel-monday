<?php

namespace KrrishHalder\LaravelMonday\Testing;

use Closure;
use KrrishHalder\LaravelMonday\MondayClient;
use PHPUnit\Framework\Assert;
use Throwable;

class MondayFake extends MondayClient
{
    /**
     * @var list<array{query: string, variables: array<string, mixed>}>
     */
    protected array $sent = [];

    /**
     * The responses are the data to return, keyed by text the query contains
     * (such as "create_item"), or a closure that gets the query and variables.
     * A Throwable is thrown instead of returned.
     *
     * @param  array<string, mixed>|Closure(string, array<string, mixed>): mixed  $responses
     */
    public function __construct(protected array|Closure $responses = [])
    {
        parent::__construct('fake-token', 'fake');
    }

    public function withToken(string $token): static
    {
        return $this;
    }

    public function withApiVersion(string $apiVersion): static
    {
        return $this;
    }

    public function query(string $query, array $variables = []): array
    {
        $this->sent[] = ['query' => $query, 'variables' => $variables];

        $data = $this->responses instanceof Closure
            ? ($this->responses)($query, $variables)
            : $this->matchingResponse($this->responses, $query, $variables);

        if ($data instanceof Throwable) {
            throw $data;
        }

        return $data ?? [];
    }

    /**
     * Uploads are answered and recorded like queries, with the file name as
     * the file variable.
     */
    public function upload(string $query, array $variables, mixed $file, string $name): array
    {
        return $this->query($query, [...$variables, 'file' => $name]);
    }

    /**
     * @param  (Closure(string, array<string, mixed>): bool)|null  $callback  Gets the query and variables.
     */
    public function assertSent(?Closure $callback = null): void
    {
        Assert::assertNotEmpty(
            $this->sent($callback),
            'No matching monday.com query was sent.',
        );
    }

    /**
     * @param  Closure(string, array<string, mixed>): bool  $callback  Gets the query and variables.
     */
    public function assertNotSent(Closure $callback): void
    {
        Assert::assertEmpty(
            $this->sent($callback),
            'A monday.com query that should not have been sent was sent.',
        );
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->sent, "Expected {$count} monday.com queries, got ".count($this->sent).'.');
    }

    public function assertNothingSent(): void
    {
        Assert::assertEmpty($this->sent, 'monday.com queries were sent.');
    }

    /**
     * The queries that were sent, optionally only the ones the callback accepts.
     *
     * @param  (Closure(string, array<string, mixed>): bool)|null  $callback
     * @return list<array{query: string, variables: array<string, mixed>}>
     */
    public function sent(?Closure $callback = null): array
    {
        if ($callback === null) {
            return $this->sent;
        }

        return array_values(array_filter(
            $this->sent,
            fn (array $sent) => $callback($sent['query'], $sent['variables']),
        ));
    }

    /**
     * @param  array<string, mixed>  $responses
     * @param  array<string, mixed>  $variables
     */
    protected function matchingResponse(array $responses, string $query, array $variables): mixed
    {
        foreach ($responses as $text => $data) {
            if (str_contains($query, (string) $text)) {
                return $data instanceof Closure ? $data($query, $variables) : $data;
            }
        }

        return [];
    }
}
