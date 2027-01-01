<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class WritingItemsTest extends TestCase
{
    public function test_create_sends_the_column_values_as_a_json_string(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_item' => self::item('Acme')]])]);

        $item = Monday::items()->create(1, 'Acme', [
            'status' => Columns::status('Done'),
            'numbers' => 42,
            'text' => 'Plain text',
        ], groupId: 'topics', createLabelsIfMissing: true);

        $this->assertSame('Acme', $item->name);
        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'board' => '1',
            'name' => 'Acme',
            'group' => 'topics',
            'values' => '{"status":{"label":"Done"},"numbers":"42","text":"Plain text"}',
            'createLabels' => true,
        ] && str_contains($request['query'], 'create_item (board_id: $board'));
    }

    public function test_create_leaves_out_what_you_do_not_pass(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_item' => self::item('Acme')]])]);

        Monday::items()->create('1', 'Acme');

        Http::assertSent(fn (Request $request) => $request['variables'] === ['board' => '1', 'name' => 'Acme']);
    }

    public function test_update_changes_only_the_given_columns(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['change_multiple_column_values' => self::item('Acme')]])]);

        Monday::items()->update(1, 10, ['status' => Columns::status(0), 'text' => Columns::clear()]);

        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'board' => '1',
            'item' => '10',
            'values' => '{"status":{"index":0},"text":null}',
        ]);
    }

    public function test_rename_updates_the_name_column(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['change_multiple_column_values' => self::item('Acme Inc.')]])]);

        $this->assertSame('Acme Inc.', Monday::items()->rename(1, 10, 'Acme Inc.')->name);

        Http::assertSent(fn (Request $request) => $request['variables']['values'] === '{"name":"Acme Inc."}');
    }

    public function test_move_archive_and_delete(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['move_item_to_group' => self::item('Acme', group: 'Won')]])
            ->push(['data' => ['archive_item' => ['id' => '10']]])
            ->push(['data' => ['delete_item' => ['id' => '10']]]);

        $this->assertSame('Won', Monday::items()->move(10, 'group_won')->group->title);
        Monday::items()->archive(10);
        Monday::items()->delete(10);

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->values();
        $this->assertSame(['item' => '10', 'group' => 'group_won'], $sent[0]['variables']);
        $this->assertStringContainsString('archive_item (item_id: $item)', $sent[1]['query']);
        $this->assertStringContainsString('delete_item (item_id: $item)', $sent[2]['query']);
    }

    public function test_column_values_must_be_keyed_by_column_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Monday::items()->create(1, 'Acme', [Columns::status('Done')]);
    }

    public function test_update_needs_at_least_one_column_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Monday::items()->update(1, 10, []);
    }

    public function test_a_missing_item_in_the_response_throws(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_item' => null]])]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage('monday.com returned no item for create_item.');

        Monday::items()->create(1, 'Acme');
    }

    public function test_create_subitem_under_an_item(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_subitem' => [
            ...self::item('Call the CEO'), 'board' => ['id' => '2'], 'parent_item' => ['id' => '10'],
        ]]])]);

        $subitem = Monday::items()->createSubitem(10, 'Call the CEO', ['status' => Columns::status('Working on it')], createLabelsIfMissing: true);

        $this->assertSame(['Call the CEO', '10', '2'], [$subitem->name, $subitem->parentItemId, $subitem->boardId]);
        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'parent' => '10',
            'name' => 'Call the CEO',
            'values' => '{"status":{"label":"Working on it"}}',
            'createLabels' => true,
        ] && str_contains($request['query'], 'create_subitem (parent_item_id: $parent'));
    }

    public function test_writing_works_with_the_fake(): void
    {
        $fake = Monday::fake(['create_item' => ['create_item' => self::item('Acme')]]);

        $this->assertSame('Acme', Monday::items()->create(1, 'Acme', ['status' => Columns::status('Done')])->name);

        $fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'create_item')
            && json_decode($variables['values'], true) === ['status' => ['label' => 'Done']]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $name, string $group = 'New'): array
    {
        return [
            'id' => '10',
            'name' => $name,
            'state' => 'active',
            'board' => ['id' => '1'],
            'group' => ['id' => 'topics', 'title' => $group],
            'column_values' => [],
        ];
    }
}
