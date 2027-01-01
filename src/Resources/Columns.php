<?php

namespace KrrishHalder\LaravelMonday\Resources;

use KrrishHalder\LaravelMonday\Data\Column;
use KrrishHalder\LaravelMonday\Enums\ColumnType;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;

final class Columns
{
    public function __construct(private readonly MondayClient $client) {}

    /**
     * Add a column to a board.
     *
     * @param  array<string, mixed>  $defaults  The column's settings, such as a status column's labels: ['labels' => [1 => 'High', 2 => 'Low']].
     * @param  string|null  $id  Your own column ID, such as "priority". monday.com makes one up otherwise.
     * @param  string|null  $after  The ID of the column to add it after. It goes last otherwise.
     */
    public function create(
        int|string $boardId,
        string $title,
        ColumnType|string $type,
        ?string $description = null,
        array $defaults = [],
        ?string $id = null,
        ?string $after = null,
    ): Column {
        return $this->mutation(
            'create_column',
            'mutation ($board: ID!, $title: String!, $type: ColumnType!, $description: String, $defaults: JSON, $id: String, $after: ID) {
                create_column (board_id: $board, title: $title, column_type: $type, description: $description, defaults: $defaults, id: $id, after_column_id: $after) { '.Boards::COLUMN_FIELDS.' }
            }',
            array_filter([
                'board' => (string) $boardId,
                'title' => $title,
                'type' => $type instanceof ColumnType ? $type->value : $type,
                'description' => $description,
                'defaults' => $defaults === [] ? null : json_encode($defaults, JSON_THROW_ON_ERROR),
                'id' => $id,
                'after' => $after,
            ], fn ($value) => $value !== null),
        );
    }

    public function rename(int|string $boardId, string $columnId, string $title): Column
    {
        return $this->metadata($boardId, $columnId, 'title', $title);
    }

    public function changeDescription(int|string $boardId, string $columnId, string $description): Column
    {
        return $this->metadata($boardId, $columnId, 'description', $description);
    }

    /**
     * Delete a column and its values.
     */
    public function delete(int|string $boardId, string $columnId): void
    {
        $this->client->query(
            'mutation ($board: ID!, $column: String!) { delete_column (board_id: $board, column_id: $column) { id } }',
            ['board' => (string) $boardId, 'column' => $columnId],
        );
    }

    private function metadata(int|string $boardId, string $columnId, string $property, string $value): Column
    {
        return $this->mutation(
            'change_column_metadata',
            'mutation ($board: ID!, $column: String!, $value: String!) {
                change_column_metadata (board_id: $board, column_id: $column, column_property: '.$property.', value: $value) { '.Boards::COLUMN_FIELDS.' }
            }',
            ['board' => (string) $boardId, 'column' => $columnId, 'value' => $value],
        );
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function mutation(string $name, string $mutation, array $variables): Column
    {
        $column = $this->client->query($mutation, $variables)[$name] ?? null;

        if (! is_array($column)) {
            throw new MondayException("monday.com returned no column for {$name}.");
        }

        return Column::fromArray($column);
    }
}
