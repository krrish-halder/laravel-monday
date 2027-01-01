<?php

namespace KrrishHalder\LaravelMonday\Data;

use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Support\Arr;

final readonly class Board
{
    /**
     * @param  Collection<int, Group>  $groups  Only loaded by Monday::boards()->find().
     * @param  Collection<int, Column>  $columns  Only loaded by Monday::boards()->find().
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $description,
        /** active, archived or deleted. */
        public ?string $state,
        /** public, private or share. */
        public ?string $kind,
        public ?string $workspaceId,
        public ?int $itemsCount,
        public ?string $url,
        public Collection $groups,
        public Collection $columns,
        /** board, sub_items_board, document or custom_object. */
        public ?string $type = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            name: (string) ($data['name'] ?? ''),
            description: $data['description'] ?? null,
            state: $data['state'] ?? null,
            kind: $data['board_kind'] ?? null,
            workspaceId: isset($data['workspace_id']) ? (string) $data['workspace_id'] : null,
            itemsCount: isset($data['items_count']) ? (int) $data['items_count'] : null,
            url: $data['url'] ?? null,
            groups: collect(Arr::rows($data['groups'] ?? null))->map(fn (array $group) => Group::fromArray($group))->values(),
            columns: collect(Arr::rows($data['columns'] ?? null))->map(fn (array $column) => Column::fromArray($column))->values(),
            type: $data['type'] ?? null,
        );
    }

    /**
     * The column with this ID or title.
     */
    public function column(string $idOrTitle): ?Column
    {
        return $this->columns->first(fn (Column $column) => $column->id === $idOrTitle)
            ?? $this->columns->first(fn (Column $column) => $column->title === $idOrTitle);
    }

    /**
     * The group with this ID or title.
     */
    public function group(string $idOrTitle): ?Group
    {
        return $this->groups->first(fn (Group $group) => $group->id === $idOrTitle)
            ?? $this->groups->first(fn (Group $group) => $group->title === $idOrTitle);
    }
}
