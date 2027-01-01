<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;

final class Boards
{
    public const FIELDS = 'id name description state board_kind type workspace_id items_count url';

    public const GROUP_FIELDS = 'id title color position archived';

    public const COLUMN_FIELDS = 'id title type description settings archived';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * One page of boards, without their groups and columns.
     *
     * @param  list<int|string>  $ids  Only these boards.
     * @param  string|null  $state  active (monday.com's default), archived, deleted or all.
     * @param  list<int|string>  $workspaceIds  Only boards in these workspaces.
     * @return Collection<int, Board>
     */
    public function list(
        array $ids = [],
        int $limit = 25,
        int $page = 1,
        ?string $state = null,
        array $workspaceIds = [],
    ): Collection {
        $variables = array_filter([
            'ids' => array_map('strval', $ids),
            'limit' => $limit,
            'page' => $page,
            'state' => $state,
            'workspaceIds' => array_map('strval', $workspaceIds),
        ], fn ($value) => $value !== null && $value !== []);

        $data = $this->client->query(
            'query ($ids: [ID!], $limit: Int, $page: Int, $state: State, $workspaceIds: [ID]) {
                boards (ids: $ids, limit: $limit, page: $page, state: $state, workspace_ids: $workspaceIds) { '.self::FIELDS.' }
            }',
            $variables,
        );

        return collect(Arr::rows($data['boards'] ?? null))->map(fn (array $board) => Board::fromArray($board))->values();
    }

    /**
     * The board with this ID, with its groups and columns, or null if there's
     * no such board or you can't see it.
     */
    public function find(int|string $id): ?Board
    {
        $data = $this->client->query(
            'query ($ids: [ID!]) {
                boards (ids: $ids) {
                    '.self::FIELDS.'
                    groups { '.self::GROUP_FIELDS.' }
                    columns { '.self::COLUMN_FIELDS.' }
                }
            }',
            ['ids' => [(string) $id]],
        );

        $board = $data['boards'][0] ?? null;

        return is_array($board) ? Board::fromArray($board) : null;
    }
}
