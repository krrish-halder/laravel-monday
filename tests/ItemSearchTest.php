<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\Testing\MondayFake;

class ItemSearchTest extends TestCase
{
    private const BOARD = [
        'id' => '1',
        'name' => 'Deals',
        'columns' => [
            ['id' => 'name', 'title' => 'Name', 'type' => 'name', 'settings' => []],
            ['id' => 'stage', 'title' => 'Stage', 'type' => 'status', 'settings' => ['labels' => [
                ['id' => 0, 'label' => 'Working on it', 'index' => 0],
                ['id' => 1, 'label' => 'Done', 'index' => 1],
                ['id' => 2, 'label' => 'Stuck', 'index' => 2],
            ]]],
            ['id' => 'tags', 'title' => 'Tags', 'type' => 'dropdown', 'settings' => ['labels' => [
                ['id' => 1, 'label' => 'Hot'],
                ['id' => 2, 'label' => 'Cold'],
            ]]],
            ['id' => 'amount', 'title' => 'Amount', 'type' => 'numbers', 'settings' => []],
            ['id' => 'due', 'title' => 'Due', 'type' => 'date', 'settings' => []],
            ['id' => 'owner', 'title' => 'Owner', 'type' => 'people', 'settings' => []],
            ['id' => 'company', 'title' => 'Company', 'type' => 'text', 'settings' => []],
        ],
    ];

    public function test_conditions_become_the_rules_monday_expects(): void
    {
        $this->fakeBoard();

        $params = Monday::items()->search(1)
            ->where('Stage', 'Done')
            ->whereIn('stage', ['Stuck', 0])
            ->where('Tags', '!=', 'Cold')
            ->where('Amount', '>', 100)
            ->where('Amount', 'between', [30, 100])
            ->where('Due', '2027-01-10')
            ->where('Due', '<=', CarbonImmutable::parse('2027-01-31 15:00'))
            ->where('Due', 'between', ['2027-01-01', CarbonImmutable::parse('2027-01-31')])
            ->where('Due', 'TODAY')
            ->where('Owner', 7)
            ->where('Owner', 'team-3')
            ->where('Company', 'contains_text', 'acme')
            ->whereNotIn('Company', ['Globex'])
            ->whereEmpty('Due')
            ->whereNotEmpty('company')
            ->where('Company', null)
            ->orderBy('Amount', 'DESC')
            ->orderBy('name')
            ->queryParams();

        $rule = fn (string $column, string $operator, array $values) => ['column_id' => $column, 'compare_value' => $values, 'operator' => $operator];

        $this->assertSame([
            'rules' => [
                // Labels by name become their IDs.
                $rule('stage', 'any_of', [1]),
                $rule('stage', 'any_of', [2, 0]),
                $rule('tags', 'not_any_of', [2]),
                $rule('amount', 'greater_than', [100]),
                // monday.com fails on between for numbers, so it's split in two.
                $rule('amount', 'greater_than_or_equals', [30]),
                $rule('amount', 'lower_than_or_equal', [100]),
                // A single day needs EXACT in front.
                $rule('due', 'any_of', ['EXACT', '2027-01-10']),
                $rule('due', 'lower_than_or_equal', ['EXACT', '2027-01-31']),
                $rule('due', 'between', ['2027-01-01', '2027-01-31']),
                $rule('due', 'any_of', ['TODAY']),
                // People by user ID, or a team as monday.com writes it.
                $rule('owner', 'any_of', ['person-7']),
                $rule('owner', 'any_of', ['team-3']),
                $rule('company', 'contains_text', ['acme']),
                $rule('company', 'not_any_of', ['Globex']),
                $rule('due', 'is_empty', []),
                $rule('company', 'is_not_empty', []),
                $rule('company', 'is_empty', []),
            ],
            'order_by' => [
                ['column_id' => 'amount', 'direction' => 'desc'],
                ['column_id' => 'name', 'direction' => 'asc'],
            ],
        ], $params);
    }

    public function test_match_any_joins_the_conditions_with_or(): void
    {
        $this->fakeBoard();

        $params = Monday::items()->search(1)->where('Stage', 'Done')->where('Company', 'Globex')->matchAny()->queryParams();

        $this->assertSame('or', $params['operator']);
        $this->assertCount(2, $params['rules']);
    }

    public function test_get_sends_the_filters_with_the_first_page(): void
    {
        $fake = $this->fakeBoard(pages: [
            ['cursor' => 'page-2', 'items' => [['id' => '10', 'name' => 'Acme deal']]],
            ['cursor' => null, 'items' => [['id' => '11', 'name' => 'Initech deal']]],
        ]);

        $names = Monday::items()->search(1)->where('Stage', 'Done')->get(perPage: 1)->pluck('name')->all();

        $this->assertSame(['Acme deal', 'Initech deal'], $names);
        $fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'items_page (limit: $limit, query_params: $query)')
            && $variables === ['ids' => ['1'], 'limit' => 1, 'query' => ['rules' => [
                ['column_id' => 'stage', 'compare_value' => [1], 'operator' => 'any_of'],
            ]]]);
        // The cursor remembers the filters.
        $fake->assertSent(fn (string $query, array $variables) => $variables === ['cursor' => 'page-2', 'limit' => 1]);
    }

    public function test_first_fetches_a_single_item(): void
    {
        $fake = $this->fakeBoard(pages: [['cursor' => 'more', 'items' => [['id' => '10', 'name' => 'Acme deal']]]]);

        $this->assertSame('Acme deal', Monday::items()->search(1)->orderBy('Amount')->first()->name);
        $fake->assertSent(fn (string $query, array $variables) => ($variables['limit'] ?? null) === 1);
        $fake->assertNotSent(fn (string $query) => str_contains($query, 'next_items_page'));
    }

    public function test_a_search_without_conditions_skips_the_column_lookup(): void
    {
        $fake = $this->fakeBoard(pages: [['cursor' => null, 'items' => []]]);

        $this->assertSame([], Monday::items()->search(1)->queryParams());
        Monday::items()->search(1)->get()->all();

        $fake->assertSentCount(1);
        $fake->assertSent(fn (string $query, array $variables) => $variables === ['ids' => ['1'], 'limit' => 100]);
    }

    public function test_a_label_that_does_not_exist_is_an_error_instead_of_no_results(): void
    {
        $this->fakeBoard();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Stage has no label "Dne". Its labels are: Working on it, Done, Stuck.');

        Monday::items()->search(1)->where('Stage', 'Dne')->queryParams();
    }

    public function test_a_column_that_does_not_exist_is_an_error(): void
    {
        $this->fakeBoard();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The board Deals has no column Price. Its columns are: Name (name), Stage (stage)');

        Monday::items()->search(1)->where('Price', '>', 10)->queryParams();
    }

    public function test_a_board_that_does_not_exist_is_an_error(): void
    {
        Monday::fake(['columns {' => ['boards' => []]]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage("Board 404 doesn't exist, or your token can't see it.");

        Monday::items()->search(404)->where('Stage', 'Done')->queryParams();
    }

    public function test_unknown_operators_and_bad_values_are_errors(): void
    {
        $search = Monday::items()->search(1);

        foreach ([
            fn () => $search->where('Amount', 'like', 10),
            fn () => $search->orderBy('Amount', 'up'),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected an exception.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->fakeBoard();
        $this->expectExceptionMessage('between needs two values: [from, to].');

        Monday::items()->search(1)->where('Amount', 'between', [30])->queryParams();
    }

    /**
     * @param  list<array<string, mixed>>  $pages
     */
    private function fakeBoard(array $pages = []): MondayFake
    {
        return Monday::fake(function (string $query, array $variables) use ($pages) {
            if (str_contains($query, 'columns {')) {
                return ['boards' => [self::BOARD]];
            }

            if (str_contains($query, 'next_items_page')) {
                return ['next_items_page' => $pages[1] ?? ['cursor' => null, 'items' => []]];
            }

            return ['boards' => [['items_page' => $pages[0] ?? ['cursor' => null, 'items' => []]]]];
        });
    }
}
