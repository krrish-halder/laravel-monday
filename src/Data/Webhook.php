<?php

namespace KrrishHalder\LaravelMonday\Data;

/**
 * A webhook subscription on a board.
 */
final readonly class Webhook
{
    /**
     * @param  string  $event  Such as "create_item". See KrrishHalder\LaravelMonday\Enums\WebhookEvent.
     * @param  array<string, mixed>  $config  Such as the column of a change_specific_column_value webhook.
     */
    public function __construct(
        public string $id,
        public ?string $boardId,
        public string $event,
        public array $config = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $config = $data['config'] ?? [];

        return new self(
            id: (string) $data['id'],
            boardId: isset($data['board_id']) ? (string) $data['board_id'] : null,
            event: (string) ($data['event'] ?? ''),
            config: is_string($config) ? (json_decode($config, true) ?: []) : (array) $config,
        );
    }
}
