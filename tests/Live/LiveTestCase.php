<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Illuminate\Support\Str;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\Tests\TestCase;

/**
 * Tests that run against a real monday.com account, and only when
 * MONDAY_LIVE_API_TOKEN is set. Use a developer account: the tests create
 * private boards and delete them afterwards, which moves them to
 * monday.com's trash. Give each test class the #[Group('live')] attribute.
 */
abstract class LiveTestCase extends TestCase
{
    /**
     * @var list<string>
     */
    private array $boardIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $token = getenv('MONDAY_LIVE_API_TOKEN');

        if (! is_string($token) || $token === '') {
            $this->markTestSkipped('Set MONDAY_LIVE_API_TOKEN to run the tests against monday.com.');
        }

        config(['monday.token' => $token]);
    }

    protected function tearDown(): void
    {
        foreach ($this->boardIds as $boardId) {
            Monday::query('mutation ($id: ID!) { delete_board (board_id: $id) { id } }', ['id' => $boardId]);
        }

        parent::tearDown();
    }

    /**
     * A private board that's deleted after the test.
     */
    protected function createBoard(): string
    {
        $id = Monday::query(
            'mutation ($name: String!) { create_board (board_name: $name, board_kind: private) { id } }',
            ['name' => 'laravel-monday test '.Str::random(6)],
        )['create_board']['id'];

        $this->boardIds[] = $id;

        return $id;
    }

    /**
     * Add a column of this type and return its ID.
     */
    protected function createColumn(string $boardId, string $type, ?string $title = null): string
    {
        return Monday::query(
            'mutation ($board: ID!, $type: ColumnType!, $title: String!) { create_column (board_id: $board, title: $title, column_type: $type) { id } }',
            ['board' => $boardId, 'type' => $type, 'title' => $title ?? ucfirst(str_replace('_', ' ', $type))],
        )['create_column']['id'];
    }
}
