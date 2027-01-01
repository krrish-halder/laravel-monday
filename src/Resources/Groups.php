<?php

namespace KrrishHalder\LaravelMonday\Resources;

use KrrishHalder\LaravelMonday\Data\Group;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;

final class Groups
{
    public function __construct(private readonly MondayClient $client) {}

    /**
     * Add a group at the top of a board.
     *
     * @param  string|null  $color  A hex color from monday.com's group colors, such as "#00c875". monday.com uses its default color for any other value.
     */
    public function create(int|string $boardId, string $title, ?string $color = null): Group
    {
        return $this->mutation(
            'create_group',
            'mutation ($board: ID!, $title: String!, $color: String) {
                create_group (board_id: $board, group_name: $title, group_color: $color) { '.Boards::GROUP_FIELDS.' }
            }',
            array_filter(['board' => (string) $boardId, 'title' => $title, 'color' => $color], fn ($value) => $value !== null),
        );
    }

    public function rename(int|string $boardId, string $groupId, string $title): Group
    {
        return $this->mutation(
            'update_group',
            'mutation ($board: ID!, $group: String!, $title: String!) {
                update_group (board_id: $board, group_id: $group, group_attribute: title, new_value: $title) { '.Boards::GROUP_FIELDS.' }
            }',
            ['board' => (string) $boardId, 'group' => $groupId, 'title' => $title],
        );
    }

    /**
     * Copy a group and its items. The copy goes right below the group, or at
     * the top of the board with $addToTop.
     */
    public function duplicate(int|string $boardId, string $groupId, ?string $title = null, bool $addToTop = false): Group
    {
        return $this->mutation(
            'duplicate_group',
            'mutation ($board: ID!, $group: String!, $title: String, $addToTop: Boolean) {
                duplicate_group (board_id: $board, group_id: $group, group_title: $title, add_to_top: $addToTop) { '.Boards::GROUP_FIELDS.' }
            }',
            array_filter([
                'board' => (string) $boardId,
                'group' => $groupId,
                'title' => $title,
                'addToTop' => $addToTop ?: null,
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * Archive a group and its items.
     */
    public function archive(int|string $boardId, string $groupId): void
    {
        $this->client->query(
            'mutation ($board: ID!, $group: String!) { archive_group (board_id: $board, group_id: $group) { id } }',
            ['board' => (string) $boardId, 'group' => $groupId],
        );
    }

    /**
     * Delete a group and its items.
     */
    public function delete(int|string $boardId, string $groupId): void
    {
        $this->client->query(
            'mutation ($board: ID!, $group: String!) { delete_group (board_id: $board, group_id: $group) { id } }',
            ['board' => (string) $boardId, 'group' => $groupId],
        );
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function mutation(string $name, string $mutation, array $variables): Group
    {
        $group = $this->client->query($mutation, $variables)[$name] ?? null;

        if (! is_array($group)) {
            throw new MondayException("monday.com returned no group for {$name}.");
        }

        return Group::fromArray($group);
    }
}
