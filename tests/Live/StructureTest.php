<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Enums\ColumnType;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class StructureTest extends LiveTestCase
{
    public function test_groups(): void
    {
        $boardId = $this->createBoard();

        $group = Monday::groups()->create($boardId, 'Negotiation', color: '#fdab3d');
        $this->assertSame(['Negotiation', '#fdab3d'], [$group->title, $group->color]);

        $this->assertSame('Negotiating', Monday::groups()->rename($boardId, $group->id, 'Negotiating')->title);
        $copy = Monday::groups()->duplicate($boardId, $group->id, 'Negotiating copy');
        $this->assertSame('Negotiating copy', $copy->title);

        Monday::groups()->archive($boardId, $copy->id);
        Monday::groups()->delete($boardId, $group->id);

        // Archived and deleted groups aren't listed.
        $titles = Monday::boards()->find($boardId)->groups->pluck('title')->all();
        $this->assertNotContains('Negotiating', $titles);
        $this->assertNotContains('Negotiating copy', $titles);
    }

    public function test_columns(): void
    {
        $boardId = $this->createBoard();
        $this->createColumn($boardId, 'status', 'Stage');
        $stageId = Monday::boards()->find($boardId)->column('Stage')->id;

        $column = Monday::columns()->create(
            $boardId,
            'Risk',
            ColumnType::Status,
            description: 'Deal risk',
            defaults: ['labels' => [1 => 'High', 2 => 'Low']],
            id: 'risk',
            after: $stageId,
        );

        $this->assertSame(['risk', 'status', 'Deal risk', [1 => 'High', 2 => 'Low']], [$column->id, $column->type, $column->description, $column->labels()]);
        $this->assertSame(['name', $stageId, 'risk'], Monday::boards()->find($boardId)->columns->pluck('id')->take(3)->all());

        $this->assertSame('Deal risk', Monday::columns()->rename($boardId, 'risk', 'Deal risk')->title);
        $this->assertSame('How risky', Monday::columns()->changeDescription($boardId, 'risk', 'How risky')->description);

        Monday::columns()->delete($boardId, 'risk');
        $this->assertNull(Monday::boards()->find($boardId)->column('risk'));
    }

    public function test_subitems(): void
    {
        $item = Monday::items()->create($this->createBoard(), 'Acme deal');

        $first = Monday::items()->createSubitem($item->id, 'Call the CEO');
        $second = Monday::items()->createSubitem($item->id, 'Send the contract', ['status' => Columns::status('Sent')], createLabelsIfMissing: true);

        // monday.com puts subitems on a board of their own.
        $this->assertSame($item->id, $first->parentItemId);
        $this->assertNotSame($item->boardId, $first->boardId);
        $this->assertSame('Sent', $second->text('status'));

        $this->assertSame([$first->id, $second->id], Monday::items()->subitems($item->id)->pluck('id')->all());
        $this->assertNull(Monday::items()->find($item->id)->parentItemId);
        $this->assertTrue(Monday::items()->subitems($first->id)->isEmpty());
    }
}
