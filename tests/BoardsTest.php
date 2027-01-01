<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\Data\Column;
use KrrishHalder\LaravelMonday\Facades\Monday;

class BoardsTest extends TestCase
{
    public function test_list_returns_one_page_of_boards(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['boards' => [
            ['id' => '1', 'name' => 'Leads', 'description' => null, 'state' => 'active', 'board_kind' => 'public', 'type' => 'board', 'workspace_id' => '7', 'items_count' => 12, 'url' => 'https://x.monday.com/boards/1'],
            ['id' => '2', 'name' => 'Deals', 'state' => 'active', 'board_kind' => 'private', 'workspace_id' => null, 'items_count' => 0],
        ]]])]);

        $boards = Monday::boards()->list(limit: 10, page: 2, workspaceIds: [7]);

        $this->assertCount(2, $boards);
        $this->assertInstanceOf(Board::class, $boards[0]);
        $this->assertSame(['1', 'Leads', 'active', 'public', 'board', '7', 12], [
            $boards[0]->id, $boards[0]->name, $boards[0]->state, $boards[0]->kind, $boards[0]->type, $boards[0]->workspaceId, $boards[0]->itemsCount,
        ]);
        $this->assertNull($boards[1]->workspaceId);
        $this->assertNull($boards[1]->type);
        $this->assertTrue($boards[0]->groups->isEmpty());

        // Filters you don't pass are left out, so monday.com uses its defaults.
        Http::assertSent(fn (Request $request) => $request['variables'] === ['limit' => 10, 'page' => 2, 'workspaceIds' => ['7']]
            && str_contains($request['query'], 'boards (ids: $ids, limit: $limit'));
    }

    public function test_find_returns_a_board_with_its_groups_and_columns(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['boards' => [[
            'id' => '1', 'name' => 'Leads', 'state' => 'active',
            'groups' => [
                ['id' => 'topics', 'title' => 'New', 'color' => '#579bfc', 'position' => '65536', 'archived' => false],
                ['id' => 'group_2', 'title' => 'Won', 'color' => '#00c875', 'position' => '65537', 'archived' => false],
            ],
            'columns' => [
                ['id' => 'name', 'title' => 'Name', 'type' => 'name', 'settings' => []],
                ['id' => 'status', 'title' => 'Stage', 'type' => 'status', 'settings' => ['labels' => [['id' => 1, 'label' => 'Done']]]],
            ],
        ]]]])]);

        $board = Monday::boards()->find(1);

        $this->assertSame('Leads', $board->name);
        $this->assertCount(2, $board->groups);
        $this->assertSame('group_2', $board->group('Won')->id);
        $this->assertSame('Won', $board->group('group_2')->title);
        $this->assertSame('status', $board->column('Stage')->type);
        $this->assertSame([['id' => 1, 'label' => 'Done']], $board->column('status')->settings['labels']);
        $this->assertNull($board->column('missing'));

        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['1']]
            && str_contains($request['query'], 'groups {')
            && str_contains($request['query'], 'columns {'));
    }

    public function test_column_labels_are_the_labels_you_can_pick_keyed_by_id(): void
    {
        $status = Column::fromArray(['id' => 'status', 'title' => 'Stage', 'type' => 'status', 'settings' => ['labels' => [
            ['id' => 0, 'label' => 'Working on it', 'index' => 1, 'is_deactivated' => false],
            ['id' => 1, 'label' => 'Done', 'index' => 2, 'is_deactivated' => false],
            ['id' => 2, 'label' => 'Stuck', 'index' => 3, 'is_deactivated' => true],
            ['id' => 3, 'label' => 'In review', 'index' => 0, 'is_deactivated' => false],
        ]]]);

        // In the order monday.com shows them, and without deactivated labels.
        $this->assertSame([3 => 'In review', 0 => 'Working on it', 1 => 'Done'], $status->labels());

        $dropdown = Column::fromArray(['id' => 'tags', 'title' => 'Tags', 'type' => 'dropdown', 'settings' => ['labels' => [
            ['id' => 2, 'label' => 'Hot', 'is_deactivated' => false],
            ['id' => 1, 'label' => 'Enterprise', 'is_deactivated' => false],
        ]]]);

        $this->assertSame([2 => 'Hot', 1 => 'Enterprise'], $dropdown->labels());
        $this->assertSame([], Column::fromArray(['id' => 'text', 'title' => 'Notes', 'type' => 'text', 'settings' => []])->labels());
    }

    public function test_find_returns_null_for_a_board_that_does_not_exist(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['boards' => []]])]);

        $this->assertNull(Monday::boards()->find(404));
    }

    public function test_boards_work_with_the_fake(): void
    {
        Monday::fake(['boards' => ['boards' => [['id' => '1', 'name' => 'Leads']]]]);

        $this->assertSame('Leads', Monday::boards()->find(1)->name);
    }
}
