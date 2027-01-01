<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Data\Column;
use KrrishHalder\LaravelMonday\Data\Group;
use KrrishHalder\LaravelMonday\Enums\ColumnType;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class GroupsAndColumnsTest extends TestCase
{
    public function test_create_a_group(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_group' => self::group('Negotiation')]])]);

        $group = Monday::groups()->create(1, 'Negotiation', color: '#fdab3d');

        $this->assertInstanceOf(Group::class, $group);
        $this->assertSame(['group_1', 'Negotiation'], [$group->id, $group->title]);
        Http::assertSent(fn (Request $request) => $request['variables'] === ['board' => '1', 'title' => 'Negotiation', 'color' => '#fdab3d']
            && str_contains($request['query'], 'create_group (board_id: $board, group_name: $title, group_color: $color)'));
    }

    public function test_rename_duplicate_archive_and_delete_a_group(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['update_group' => self::group('Negotiating')]])
            ->push(['data' => ['duplicate_group' => self::group('Negotiating copy')]])
            ->push(['data' => ['duplicate_group' => self::group('Negotiating')]])
            ->push(['data' => ['archive_group' => ['id' => 'group_1']]])
            ->push(['data' => ['delete_group' => ['id' => 'group_1']]]);

        $this->assertSame('Negotiating', Monday::groups()->rename(1, 'group_1', 'Negotiating')->title);
        $this->assertSame('Negotiating copy', Monday::groups()->duplicate(1, 'group_1', 'Negotiating copy', addToTop: true)->title);
        Monday::groups()->duplicate(1, 'group_1');
        Monday::groups()->archive(1, 'group_1');
        Monday::groups()->delete(1, 'group_1');

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->values();
        $this->assertSame(['board' => '1', 'group' => 'group_1', 'title' => 'Negotiating'], $sent[0]['variables']);
        $this->assertStringContainsString('group_attribute: title, new_value: $title', $sent[0]['query']);
        $this->assertSame(['board' => '1', 'group' => 'group_1', 'title' => 'Negotiating copy', 'addToTop' => true], $sent[1]['variables']);
        $this->assertSame(['board' => '1', 'group' => 'group_1'], $sent[2]['variables']);
        $this->assertStringContainsString('archive_group', $sent[3]['query']);
        $this->assertStringContainsString('delete_group', $sent[4]['query']);
    }

    public function test_create_a_column_with_labels_after_another_column(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_column' => [
            'id' => 'risk', 'title' => 'Risk', 'type' => 'status', 'description' => 'Deal risk',
            'settings' => ['labels' => [['id' => 1, 'label' => 'High', 'index' => 0], ['id' => 2, 'label' => 'Low', 'index' => 1]]],
        ]]])]);

        $column = Monday::columns()->create(1, 'Risk', ColumnType::Status, description: 'Deal risk', defaults: ['labels' => [1 => 'High', 2 => 'Low']], id: 'risk', after: 'stage');

        $this->assertInstanceOf(Column::class, $column);
        $this->assertSame([1 => 'High', 2 => 'Low'], $column->labels());
        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'board' => '1',
            'title' => 'Risk',
            'type' => 'status',
            'description' => 'Deal risk',
            'defaults' => '{"labels":{"1":"High","2":"Low"}}',
            'id' => 'risk',
            'after' => 'stage',
        ]);
    }

    public function test_create_a_column_with_only_the_required_arguments(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_column' => ['id' => 'text_1', 'title' => 'Notes', 'type' => 'text']]])]);

        Monday::columns()->create('1', 'Notes', 'text');

        Http::assertSent(fn (Request $request) => $request['variables'] === ['board' => '1', 'title' => 'Notes', 'type' => 'text']);
    }

    public function test_rename_describe_and_delete_a_column(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['change_column_metadata' => ['id' => 'risk', 'title' => 'Deal risk', 'type' => 'status']]])
            ->push(['data' => ['change_column_metadata' => ['id' => 'risk', 'title' => 'Deal risk', 'type' => 'status', 'description' => 'How risky']]])
            ->push(['data' => ['delete_column' => null]]);

        $this->assertSame('Deal risk', Monday::columns()->rename(1, 'risk', 'Deal risk')->title);
        $this->assertSame('How risky', Monday::columns()->changeDescription(1, 'risk', 'How risky')->description);
        Monday::columns()->delete(1, 'risk');

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0])->values();
        $this->assertStringContainsString('column_property: title, value: $value', $sent[0]['query']);
        $this->assertStringContainsString('column_property: description, value: $value', $sent[1]['query']);
        $this->assertSame(['board' => '1', 'column' => 'risk', 'value' => 'How risky'], $sent[1]['variables']);
        $this->assertSame(['board' => '1', 'column' => 'risk'], $sent[2]['variables']);
    }

    public function test_a_missing_group_or_column_in_the_response_throws(): void
    {
        Monday::fake(['create_group' => ['create_group' => null], 'create_column' => ['create_column' => null]]);

        foreach ([
            'monday.com returned no group for create_group.' => fn () => Monday::groups()->create(1, 'Won'),
            'monday.com returned no column for create_column.' => fn () => Monday::columns()->create(1, 'Notes', ColumnType::Text),
        ] as $message => $call) {
            try {
                $call();
                $this->fail('Expected an exception.');
            } catch (MondayException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function group(string $title): array
    {
        return ['id' => 'group_1', 'title' => $title, 'color' => '#fdab3d', 'position' => '65536', 'archived' => false];
    }
}
