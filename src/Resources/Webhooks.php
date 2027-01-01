<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Data\Webhook;
use KrrishHalder\LaravelMonday\Enums\WebhookEvent;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;

final class Webhooks
{
    public const FIELDS = 'id board_id event config';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * Subscribe a URL to a board event. monday.com first sends the URL a
     * challenge, which the package's webhook route answers, and fails if the
     * URL doesn't answer it.
     *
     * @param  array<string, mixed>  $config  Such as the column for WebhookEvent::ChangeSpecificColumnValue.
     */
    public function create(int|string $boardId, string $url, WebhookEvent|string $event, array $config = []): Webhook
    {
        $webhook = $this->client->query(
            'mutation ($board: ID!, $url: String!, $event: WebhookEventType!, $config: JSON) {
                create_webhook (board_id: $board, url: $url, event: $event, config: $config) { '.self::FIELDS.' }
            }',
            array_filter([
                'board' => (string) $boardId,
                'url' => $url,
                'event' => $event instanceof WebhookEvent ? $event->value : $event,
                'config' => $config === [] ? null : json_encode($config, JSON_THROW_ON_ERROR),
            ], fn ($value) => $value !== null),
        )['create_webhook'] ?? null;

        if (! is_array($webhook)) {
            throw new MondayException('monday.com returned no webhook for create_webhook.');
        }

        return Webhook::fromArray($webhook);
    }

    /**
     * The webhooks on a board.
     *
     * @return Collection<int, Webhook>
     */
    public function forBoard(int|string $boardId): Collection
    {
        $data = $this->client->query(
            'query ($board: ID!) { webhooks (board_id: $board) { '.self::FIELDS.' } }',
            ['board' => (string) $boardId],
        );

        return collect(Arr::rows($data['webhooks'] ?? null))->map(fn (array $webhook) => Webhook::fromArray($webhook))->values();
    }

    public function delete(int|string $webhookId): void
    {
        $this->client->query(
            'mutation ($id: ID!) { delete_webhook (id: $id) { id } }',
            ['id' => (string) $webhookId],
        );
    }
}
