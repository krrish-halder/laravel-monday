<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\Facades\Monday;

class ItemsTest extends TestCase
{
    public function test_find_returns_an_item_with_its_column_values(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['items' => [self::item('10', 'Acme')]]])]);

        $item = Monday::items()->find(10);

        $this->assertInstanceOf(Item::class, $item);
        $this->assertSame(['10', 'Acme', 'active', '1', 'New'], [$item->id, $item->name, $item->state, $item->boardId, $item->group->title]);
        $this->assertSame('Working on it', $item->text('status'));
        $this->assertSame(['index' => 0], $item->value('status')->value);
        $this->assertSame('status', $item->value('status')->type);
        $this->assertNull($item->value('missing'));
        $this->assertSame('2026-12-31', $item->createdAt->toDateString());

        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['10']]
            && str_contains($request['query'], 'column_values { id type text value }'));
    }

    public function test_find_returns_null_for_an_item_that_does_not_exist(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['items' => []]])]);

        $this->assertNull(Monday::items()->find(404));
    }

    public function test_subitems_returns_an_items_subitems(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['items' => [['subitems' => [
            [...self::item('20', 'Call the CEO'), 'board' => ['id' => '2'], 'parent_item' => ['id' => '10']],
            [...self::item('21', 'Send the contract'), 'board' => ['id' => '2'], 'parent_item' => ['id' => '10']],
        ]]]]])]);

        $subitems = Monday::items()->subitems(10);

        $this->assertSame(['Call the CEO', 'Send the contract'], $subitems->pluck('name')->all());
        $this->assertSame(['10', '2'], [$subitems[0]->parentItemId, $subitems[0]->boardId]);
        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['10']]
            && str_contains($request['query'], 'subitems {'));
    }

    public function test_an_item_without_a_parent_has_no_parent_item_id(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['items' => [[...self::item('10', 'Acme'), 'parent_item' => null]]]])]);

        $this->assertNull(Monday::items()->find(10)->parentItemId);
    }

    public function test_subitems_is_empty_for_an_item_that_does_not_exist(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['items' => []]])]);

        $this->assertTrue(Monday::items()->subitems(404)->isEmpty());
    }

    public function test_for_board_fetches_every_page(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['boards' => [['items_page' => ['cursor' => 'page-2', 'items' => [self::item('1', 'A'), self::item('2', 'B')]]]]]])
            ->push(['data' => ['next_items_page' => ['cursor' => null, 'items' => [self::item('3', 'C')]]]]);

        $names = Monday::items()->forBoard(99, perPage: 2)->map(fn (Item $item) => $item->name)->all();

        $this->assertSame(['A', 'B', 'C'], $names);

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->values();
        $this->assertCount(2, $sent);
        $this->assertSame(['ids' => ['99'], 'limit' => 2], $sent[0]['variables']);
        $this->assertSame(['cursor' => 'page-2', 'limit' => 2], $sent[1]['variables']);
        $this->assertStringContainsString('next_items_page (cursor: $cursor, limit: $limit)', $sent[1]['query']);
    }

    public function test_for_board_fetches_the_next_page_only_when_it_is_needed(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['boards' => [['items_page' => ['cursor' => 'page-2', 'items' => [self::item('1', 'A'), self::item('2', 'B')]]]]]]);

        $first = Monday::items()->forBoard(99, perPage: 2)->take(2)->all();

        $this->assertCount(2, $first);
        Http::assertSentCount(1);
    }

    public function test_for_board_is_empty_for_a_board_that_does_not_exist(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['boards' => []]])]);

        $this->assertTrue(Monday::items()->forBoard(404)->isEmpty());
    }

    public function test_for_board_rejects_a_page_size_monday_does_not_allow(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Monday::items()->forBoard(1, perPage: 501);
    }

    public function test_for_board_stops_when_a_fake_repeats_the_cursor(): void
    {
        Monday::fake(['items_page' => fn () => [
            'boards' => [['items_page' => ['cursor' => 'same', 'items' => [self::item('1', 'A')]]]],
            'next_items_page' => ['cursor' => 'same', 'items' => [self::item('2', 'B')]],
        ]]);

        $this->assertSame(['A', 'B'], Monday::items()->forBoard(1)->map(fn (Item $item) => $item->name)->all());
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $id, string $name): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'state' => 'active',
            'url' => "https://x.monday.com/boards/1/pulses/{$id}",
            'created_at' => '2026-12-31T10:00:00Z',
            'updated_at' => '2027-01-01T09:30:00Z',
            'board' => ['id' => '1'],
            'group' => ['id' => 'topics', 'title' => 'New'],
            'column_values' => [
                ['id' => 'status', 'type' => 'status', 'text' => 'Working on it', 'value' => '{"index":0}'],
                ['id' => 'date', 'type' => 'date', 'text' => '', 'value' => null],
            ],
        ];
    }
}
