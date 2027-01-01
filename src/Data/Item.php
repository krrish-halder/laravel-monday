<?php

namespace KrrishHalder\LaravelMonday\Data;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Support\Arr;

final readonly class Item
{
    /**
     * @param  Collection<string, ColumnValue>  $columnValues  Keyed by column ID.
     */
    public function __construct(
        public string $id,
        public string $name,
        /** active, archived or deleted. */
        public ?string $state,
        public ?string $boardId,
        public ?Group $group,
        public Collection $columnValues,
        public ?string $url = null,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $updatedAt = null,
        /** For subitems, the item they're under. */
        public ?string $parentItemId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            name: (string) ($data['name'] ?? ''),
            state: $data['state'] ?? null,
            boardId: isset($data['board']['id']) ? (string) $data['board']['id'] : null,
            group: isset($data['group']) ? Group::fromArray($data['group']) : null,
            columnValues: collect(Arr::rows($data['column_values'] ?? null))
                ->map(fn (array $value) => ColumnValue::fromArray($value))
                ->keyBy(fn (ColumnValue $value) => $value->id),
            url: $data['url'] ?? null,
            createdAt: isset($data['created_at']) ? CarbonImmutable::parse($data['created_at']) : null,
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse($data['updated_at']) : null,
            parentItemId: isset($data['parent_item']['id']) ? (string) $data['parent_item']['id'] : null,
        );
    }

    /**
     * The value of the column with this ID.
     */
    public function value(string $columnId): ?ColumnValue
    {
        return $this->columnValues->get($columnId);
    }

    /**
     * The text monday.com shows for the column with this ID.
     */
    public function text(string $columnId): ?string
    {
        return $this->value($columnId)?->text;
    }
}
