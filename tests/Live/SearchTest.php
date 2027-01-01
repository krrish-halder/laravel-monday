<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Carbon\CarbonImmutable;
use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class SearchTest extends LiveTestCase
{
    public function test_search_items_by_their_column_values(): void
    {
        $boardId = $this->createBoard();
        $me = Monday::users()->me();

        Monday::columns()->create($boardId, 'Stage', 'status', id: 'stage');
        Monday::columns()->create($boardId, 'Tags', 'dropdown', id: 'tags');
        Monday::columns()->create($boardId, 'Amount', 'numbers', id: 'amount');
        Monday::columns()->create($boardId, 'Due', 'date', id: 'due');
        Monday::columns()->create($boardId, 'Owner', 'people', id: 'owner');
        Monday::columns()->create($boardId, 'Company', 'text', id: 'company');

        Monday::items()->create($boardId, 'Acme deal', [
            'stage' => Columns::status('Done'),
            'tags' => Columns::dropdown(['Hot']),
            'amount' => 150,
            'due' => Columns::date('2027-01-10'),
            'owner' => Columns::people([$me->id]),
            'company' => 'Acme Inc',
        ], createLabelsIfMissing: true);
        Monday::items()->create($boardId, 'Globex deal', [
            'stage' => Columns::status('Stuck'),
            'tags' => Columns::dropdown(['Cold']),
            'amount' => 40,
            'due' => Columns::date('2027-02-20'),
            'company' => 'Globex',
        ], createLabelsIfMissing: true);

        $names = fn ($search) => $search->get()->pluck('name')->sort()->values()->all();

        // Labels by name, which monday.com only matches by ID.
        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Stage', 'Done')));
        $this->assertSame(['Globex deal'], $names(Monday::items()->search($boardId)->where('Tags', 'Cold')));
        $this->assertSame(['Acme deal', 'Globex deal'], $names(Monday::items()->search($boardId)->whereIn('Stage', ['Done', 'Stuck'])));

        // between on numbers, which monday.com fails on when sent as it is.
        $this->assertSame(['Globex deal'], $names(Monday::items()->search($boardId)->where('Amount', 'between', [30, 100])));
        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Amount', '>', 100)));

        // Dates, which need "EXACT" in front.
        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Due', '2027-01-10')));
        $this->assertSame(['Globex deal'], $names(Monday::items()->search($boardId)->where('Due', '>', CarbonImmutable::parse('2027-01-31'))));
        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Due', 'between', ['2027-01-01', '2027-01-31'])));

        // People by user ID, which monday.com writes as person-ID.
        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Owner', $me->id)));

        $this->assertSame(['Acme deal'], $names(Monday::items()->search($boardId)->where('Company', 'contains_text', 'acme')));
        $this->assertSame(['Acme deal', 'Globex deal'], $names(Monday::items()->search($boardId)->where('Stage', 'Done')->where('Company', 'Globex')->matchAny()));

        $this->assertSame('Globex deal', Monday::items()->search($boardId)->whereNotEmpty('Amount')->orderBy('Amount')->first()->name);
        $this->assertSame('Acme deal', Monday::items()->search($boardId)->whereNotEmpty('Amount')->orderBy('Amount', 'desc')->first()->name);
        $this->assertNull(Monday::items()->search($boardId)->where('Stage', 'Stuck')->where('Amount', '>', 1000)->first());
    }
}
