<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;

final class Items
{
    public const FIELDS = 'id name state url created_at updated_at
        board { id }
        parent_item { id }
        group { '.Boards::GROUP_FIELDS.' }
        column_values { id type text value }';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * Create an item.
     *
     * @param  array<string, mixed>  $columnValues  Keyed by column ID. See KrrishHalder\LaravelMonday\Columns.
     * @param  string|null  $groupId  The group to create it in. The board's top group by default.
     * @param  bool  $createLabelsIfMissing  Add status and dropdown labels that don't exist yet.
     */
    public function create(
        int|string $boardId,
        string $name,
        array $columnValues = [],
        ?string $groupId = null,
        bool $createLabelsIfMissing = false,
    ): Item {
        $variables = array_filter([
            'board' => (string) $boardId,
            'name' => $name,
            'group' => $groupId,
            'values' => $columnValues === [] ? null : $this->encode($columnValues),
            'createLabels' => $createLabelsIfMissing ?: null,
        ], fn ($value) => $value !== null);

        return $this->mutation(
            'create_item',
            'mutation ($board: ID!, $name: String!, $group: String, $values: JSON, $createLabels: Boolean) {
                create_item (board_id: $board, item_name: $name, group_id: $group, column_values: $values, create_labels_if_missing: $createLabels) { '.self::FIELDS.' }
            }',
            $variables,
        );
    }

    /**
     * Change some of an item's column values. Columns you leave out keep
     * their values, and Columns::clear() empties one.
     *
     * @param  array<string, mixed>  $columnValues  Keyed by column ID. See KrrishHalder\LaravelMonday\Columns.
     * @param  bool  $createLabelsIfMissing  Add status and dropdown labels that don't exist yet.
     */
    public function update(
        int|string $boardId,
        int|string $itemId,
        array $columnValues,
        bool $createLabelsIfMissing = false,
    ): Item {
        if ($columnValues === []) {
            throw new InvalidArgumentException('Pass at least one column value to update.');
        }

        return $this->mutation(
            'change_multiple_column_values',
            'mutation ($board: ID!, $item: ID!, $values: JSON!, $createLabels: Boolean) {
                change_multiple_column_values (board_id: $board, item_id: $item, column_values: $values, create_labels_if_missing: $createLabels) { '.self::FIELDS.' }
            }',
            array_filter([
                'board' => (string) $boardId,
                'item' => (string) $itemId,
                'values' => $this->encode($columnValues),
                'createLabels' => $createLabelsIfMissing ?: null,
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * Create a subitem under an item. Its column values are keyed by the
     * columns of the subitems board, which monday.com creates with the first
     * subitem: $subitem->boardId.
     *
     * @param  array<string, mixed>  $columnValues  Keyed by column ID. See KrrishHalder\LaravelMonday\Columns.
     * @param  bool  $createLabelsIfMissing  Add status and dropdown labels that don't exist yet.
     */
    public function createSubitem(
        int|string $parentItemId,
        string $name,
        array $columnValues = [],
        bool $createLabelsIfMissing = false,
    ): Item {
        return $this->mutation(
            'create_subitem',
            'mutation ($parent: ID!, $name: String!, $values: JSON, $createLabels: Boolean) {
                create_subitem (parent_item_id: $parent, item_name: $name, column_values: $values, create_labels_if_missing: $createLabels) { '.self::FIELDS.' }
            }',
            array_filter([
                'parent' => (string) $parentItemId,
                'name' => $name,
                'values' => $columnValues === [] ? null : $this->encode($columnValues),
                'createLabels' => $createLabelsIfMissing ?: null,
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * An item's subitems. Empty if the item has none or doesn't exist.
     *
     * @return Collection<int, Item>
     */
    public function subitems(int|string $itemId): Collection
    {
        $data = $this->client->query(
            'query ($ids: [ID!]) { items (ids: $ids) { subitems { '.self::FIELDS.' } } }',
            ['ids' => [(string) $itemId]],
        );

        return collect(Arr::rows($data['items'][0]['subitems'] ?? null))->map(fn (array $item) => Item::fromArray($item))->values();
    }

    /**
     * Find a board's items by their column values:
     *
     *     Monday::items()->search($boardId)->where('Stage', 'Done')->where('Amount', '>', 100)->get()
     */
    public function search(int|string $boardId): ItemSearch
    {
        return new ItemSearch($this, new Boards($this->client), $boardId);
    }

    public function rename(int|string $boardId, int|string $itemId, string $name): Item
    {
        return $this->update($boardId, $itemId, ['name' => $name]);
    }

    public function move(int|string $itemId, string $groupId): Item
    {
        return $this->mutation(
            'move_item_to_group',
            'mutation ($item: ID!, $group: String!) { move_item_to_group (item_id: $item, group_id: $group) { '.self::FIELDS.' } }',
            ['item' => (string) $itemId, 'group' => $groupId],
        );
    }

    public function archive(int|string $itemId): void
    {
        $this->client->query(
            'mutation ($item: ID!) { archive_item (item_id: $item) { id } }',
            ['item' => (string) $itemId],
        );
    }

    public function delete(int|string $itemId): void
    {
        $this->client->query(
            'mutation ($item: ID!) { delete_item (item_id: $item) { id } }',
            ['item' => (string) $itemId],
        );
    }

    /**
     * The item with this ID, or null if there's no such item or you can't see it.
     */
    public function find(int|string $id): ?Item
    {
        $data = $this->client->query(
            'query ($ids: [ID!]) { items (ids: $ids) { '.self::FIELDS.' } }',
            ['ids' => [(string) $id]],
        );

        $item = $data['items'][0] ?? null;

        return is_array($item) ? Item::fromArray($item) : null;
    }

    /**
     * Every item on a board. Pages of $perPage items are only fetched as you
     * loop through them, so a big board doesn't load into memory at once.
     *
     * @param  int  $perPage  1 to 500 items per request.
     * @param  array<string, mixed>  $queryParams  monday.com's query_params, to filter and sort. search() builds them for you.
     * @return LazyCollection<int, Item>
     */
    public function forBoard(int|string $boardId, int $perPage = 100, array $queryParams = []): LazyCollection
    {
        if ($perPage < 1 || $perPage > 500) {
            throw new InvalidArgumentException("monday.com returns 1 to 500 items per page, not {$perPage}.");
        }

        return LazyCollection::make(function () use ($boardId, $perPage, $queryParams) {
            // The cursor remembers the filters, so only the first page needs them.
            $data = $this->client->query(
                'query ($ids: [ID!], $limit: Int!, $query: ItemsQuery) {
                    boards (ids: $ids) { items_page (limit: $limit, query_params: $query) { cursor items { '.self::FIELDS.' } } }
                }',
                $queryParams === []
                    ? ['ids' => [(string) $boardId], 'limit' => $perPage]
                    : ['ids' => [(string) $boardId], 'limit' => $perPage, 'query' => $queryParams],
            );

            $page = $data['boards'][0]['items_page'] ?? null;

            while (is_array($page)) {
                foreach ($page['items'] ?? [] as $item) {
                    yield Item::fromArray($item);
                }

                $cursor = $page['cursor'] ?? null;

                if (! is_string($cursor) || $cursor === '') {
                    return;
                }

                $page = $this->client->query(
                    'query ($cursor: String!, $limit: Int!) {
                        next_items_page (cursor: $cursor, limit: $limit) { cursor items { '.self::FIELDS.' } }
                    }',
                    ['cursor' => $cursor, 'limit' => $perPage],
                )['next_items_page'] ?? null;

                // Guards against a fake that answers every page with the same cursor.
                if (is_array($page) && ($page['cursor'] ?? null) === $cursor) {
                    $page['cursor'] = null;
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function mutation(string $name, string $mutation, array $variables): Item
    {
        $item = $this->client->query($mutation, $variables)[$name] ?? null;

        if (! is_array($item)) {
            throw new MondayException("monday.com returned no item for {$name}.");
        }

        return Item::fromArray($item);
    }

    /**
     * monday.com takes column values as a JSON object in a string.
     *
     * @param  array<mixed>  $columnValues  Checked to be keyed by column ID.
     */
    private function encode(array $columnValues): string
    {
        if (array_is_list($columnValues)) {
            throw new InvalidArgumentException('Key the column values by column ID, such as [\'status\' => Columns::status(\'Done\')].');
        }

        // monday.com expects numbers as strings.
        $columnValues = array_map(fn ($value) => is_int($value) || is_float($value) ? (string) $value : $value, $columnValues);

        return json_encode($columnValues, JSON_THROW_ON_ERROR);
    }
}
