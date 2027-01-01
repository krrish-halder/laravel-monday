<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class BoardsAndItemsTest extends LiveTestCase
{
    public function test_reading_a_board_and_its_items(): void
    {
        $boardId = $this->createBoard();
        $stage = $this->createColumn($boardId, 'status', 'Stage');

        foreach (['Alpha', 'Beta', 'Gamma'] as $name) {
            Monday::items()->create($boardId, $name, [$stage => Columns::status('Done')]);
        }

        $board = Monday::boards()->find($boardId);

        $this->assertSame('private', $board->kind);
        $this->assertSame('status', $board->column('Stage')->type);
        $this->assertNotEmpty($board->column('Stage')->settings);
        $this->assertNotEmpty($board->groups);
        $this->assertTrue(
            Monday::boards()->list(ids: [$boardId])->contains(fn (Board $listed) => $listed->id === $boardId),
        );

        // One item per page, so reading all three takes three requests.
        $items = Monday::items()->forBoard($boardId, perPage: 1)
            ->filter(fn (Item $item) => in_array($item->name, ['Alpha', 'Beta', 'Gamma'], true))
            ->values()
            ->all();

        $this->assertEqualsCanonicalizing(['Alpha', 'Beta', 'Gamma'], array_map(fn (Item $item) => $item->name, $items));
        $this->assertSame('Done', $items[0]->text($stage));
        $this->assertSame($boardId, $items[0]->boardId);

        $this->assertSame($items[0]->name, Monday::items()->find($items[0]->id)->name);
    }
}
