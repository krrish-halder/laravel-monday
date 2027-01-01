<?php

namespace KrrishHalder\LaravelMonday\Data;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Support\Arr;

/**
 * An update (a comment) on an item, or a reply to one.
 */
final readonly class Update
{
    /**
     * @param  string  $body  HTML, as monday.com stores it.
     * @param  string  $text  The body as plain text.
     * @param  Collection<int, Update>  $replies  Replies have no replies of their own.
     * @param  Collection<int, Asset>  $files  Files attached to the update.
     */
    public function __construct(
        public string $id,
        public ?string $itemId,
        public string $body,
        public string $text,
        public ?string $creatorId,
        public ?string $creatorName,
        public Collection $replies,
        public Collection $files,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $itemId  For replies, which don't include their item's ID.
     */
    public static function fromArray(array $data, ?string $itemId = null): self
    {
        $itemId = isset($data['item_id']) ? (string) $data['item_id'] : $itemId;

        return new self(
            id: (string) $data['id'],
            itemId: $itemId,
            body: (string) ($data['body'] ?? ''),
            text: (string) ($data['text_body'] ?? ''),
            creatorId: isset($data['creator_id']) ? (string) $data['creator_id'] : null,
            creatorName: $data['creator']['name'] ?? null,
            replies: collect(Arr::rows($data['replies'] ?? null))->map(fn (array $reply) => self::fromArray($reply, $itemId))->values(),
            files: collect(Arr::rows($data['assets'] ?? null))->map(fn (array $asset) => Asset::fromArray($asset))->values(),
            createdAt: isset($data['created_at']) ? CarbonImmutable::parse($data['created_at']) : null,
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse($data['updated_at']) : null,
        );
    }
}
