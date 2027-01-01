<?php

namespace KrrishHalder\LaravelMonday\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class MondayException extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $errors  The errors monday.com returned.
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        public readonly ?Response $response = null,
    ) {
        parent::__construct($message, $response?->status() ?? 0);
    }

    public static function fromResponse(Response $response): self
    {
        $errors = $response->json('errors');
        $errors = is_array($errors) ? array_values($errors) : [];

        $message = $errors[0]['message']
            ?? $response->json('error_message')
            ?? "monday.com returned HTTP {$response->status()}.";

        if (count($errors) > 1) {
            $more = count($errors) - 1;
            $message .= " (and {$more} more ".($more === 1 ? 'error' : 'errors').')';
        }

        return new self($message, $errors, $response);
    }

    public static function missingToken(): self
    {
        return new self('No monday.com API token is set. Add MONDAY_API_TOKEN to your .env file.');
    }

    /**
     * The first error's code, such as ColumnValueException or
     * COMPLEXITY_BUDGET_EXHAUSTED.
     */
    public function errorCode(): ?string
    {
        return $this->errors[0]['extensions']['code'] ?? $this->response?->json('error_code');
    }

    /**
     * Data monday.com returned next to the errors. It can answer part of a
     * query and report errors for the rest.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $data = $this->response?->json('data');

        return is_array($data) ? $data : [];
    }
}
