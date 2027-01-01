<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Illuminate\Support\Str;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Runs against a real monday.com account, and only when MONDAY_LIVE_API_TOKEN
 * is set. Use a developer account: the test creates a private board and
 * deletes it afterwards, which moves it to monday.com's trash.
 */
#[Group('live')]
class BoardsAndItemsTest extends TestCase
{
    private ?string $boardId = null;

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
        if ($this->boardId !== null) {
            Monday::query('mutation ($id: ID!) { delete_board (board_id: $id) { id } }', ['id' => $this->boardId]);
        }

        parent::tearDown();
    }

    public function test_reading_a_board_and_its_items(): void
    {
        $this->boardId = Monday::query(
            'mutation ($name: String!) { create_board (board_name: $name, board_kind: private) { id } }',
            ['name' => 'laravel-monday test '.Str::random(6)],
        )['create_board']['id'];

        $stage = Monday::query(
            'mutation ($board: ID!) { create_column (board_id: $board, title: "Stage", column_type: status) { id } }',
            ['board' => $this->boardId],
        )['create_column']['id'];

        foreach (['Alpha', 'Beta', 'Gamma'] as $name) {
            Monday::query(
                'mutation ($board: ID!, $name: String!, $values: JSON) { create_item (board_id: $board, item_name: $name, column_values: $values) { id } }',
                ['board' => $this->boardId, 'name' => $name, 'values' => json_encode([$stage => ['label' => 'Done']])],
            );
        }

        $board = Monday::boards()->find($this->boardId);

        $this->assertSame('private', $board->kind);
        $this->assertSame('status', $board->column('Stage')->type);
        $this->assertNotEmpty($board->column('Stage')->settings);
        $this->assertNotEmpty($board->groups);
        $this->assertTrue(
            Monday::boards()->list(ids: [$this->boardId])->contains(fn (Board $listed) => $listed->id === $this->boardId),
        );

        // One item per page, so reading all three takes three requests.
        $items = Monday::items()->forBoard($this->boardId, perPage: 1)
            ->filter(fn (Item $item) => in_array($item->name, ['Alpha', 'Beta', 'Gamma'], true))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(['Alpha', 'Beta', 'Gamma'], array_map(fn (Item $item) => $item->name, $items));
        $this->assertSame('Done', $items[0]->text($stage));
        $this->assertSame($this->boardId, $items[0]->boardId);

        $this->assertSame($items[0]->name, Monday::items()->find($items[0]->id)->name);
    }
}
