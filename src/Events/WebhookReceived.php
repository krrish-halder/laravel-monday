<?php

namespace KrrishHalder\LaravelMonday\Events;

use Carbon\CarbonImmutable;

/**
 * Dispatched for each webhook request monday.com sends to Route::mondayWebhooks().
 */
final class WebhookReceived
{
    /**
     * @param  string  $type  monday.com's name for what happened, which isn't
     *                        always the event you subscribed to: create_item sends "create_pulse" and
     *                        change_column_value sends "update_column_value".
     * @param  string|null  $triggerUuid  The same for every retry of one event, so you can skip repeats.
     * @param  array<string, mixed>  $payload  Everything monday.com sent in the event.
     * @param  array<string, mixed>|null  $claims  The claims of the signed token, when the request was signed.
     */
    public function __construct(
        public readonly string $type,
        public readonly ?string $boardId,
        public readonly ?string $itemId,
        public readonly ?string $userId,
        public readonly ?string $subscriptionId,
        public readonly ?string $triggerUuid,
        public readonly ?CarbonImmutable $triggeredAt,
        public readonly array $payload,
        public readonly ?array $claims = null,
    ) {}

    /**
     * @param  array<string, mixed>  $event  The "event" object of the request.
     * @param  array<string, mixed>|null  $claims
     */
    public static function fromPayload(array $event, ?array $claims = null): self
    {
        $string = fn (string $key) => isset($event[$key]) && is_scalar($event[$key]) ? (string) $event[$key] : null;

        return new self(
            type: (string) ($event['type'] ?? ''),
            boardId: $string('boardId'),
            itemId: $string('pulseId') ?? $string('itemId'),
            userId: $string('userId'),
            subscriptionId: $string('subscriptionId'),
            triggerUuid: $string('triggerUuid'),
            triggeredAt: isset($event['triggerTime']) && is_string($event['triggerTime']) ? CarbonImmutable::parse($event['triggerTime']) : null,
            payload: $event,
            claims: $claims,
        );
    }

    /**
     * A value from the payload, such as "columnId", "value", "previousValue",
     * "updateId" or "parentItemId". Dots reach into nested values.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload, $key, $default);
    }
}
