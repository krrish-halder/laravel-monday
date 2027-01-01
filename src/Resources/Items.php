<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\MondayClient;

final class Items
{
    public const FIELDS = 'id name state url created_at updated_at
        board { id }
        group { '.Boards::GROUP_FIELDS.' }
        column_values { id type text value }';

    public function __construct(private readonly MondayClient $client) {}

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
     * @return LazyCollection<int, Item>
     */
    public function forBoard(int|string $boardId, int $perPage = 100): LazyCollection
    {
        if ($perPage < 1 || $perPage > 500) {
            throw new InvalidArgumentException("monday.com returns 1 to 500 items per page, not {$perPage}.");
        }

        return LazyCollection::make(function () use ($boardId, $perPage) {
            $data = $this->client->query(
                'query ($ids: [ID!], $limit: Int!) {
                    boards (ids: $ids) { items_page (limit: $limit) { cursor items { '.self::FIELDS.' } } }
                }',
                ['ids' => [(string) $boardId], 'limit' => $perPage],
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
}
