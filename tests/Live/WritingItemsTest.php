<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Carbon\CarbonImmutable;
use KrrishHalder\LaravelMonday\Columns;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class WritingItemsTest extends LiveTestCase
{
    public function test_every_column_helper_is_accepted_by_monday(): void
    {
        $boardId = $this->createBoard();
        $me = (int) Monday::query('query { me { id } }')['me']['id'];

        $column = [];
        foreach (['status', 'dropdown', 'date', 'timeline', 'people', 'link', 'email', 'phone', 'long_text', 'checkbox', 'numbers', 'text', 'rating', 'country'] as $type) {
            $column[$type] = $this->createColumn($boardId, $type);
        }

        $item = Monday::items()->create($boardId, 'Acme', [
            $column['status'] => Columns::status('Done'),
            $column['dropdown'] => Columns::dropdown(['Hot', 'Enterprise']),
            $column['date'] => Columns::date('2027-01-15'),
            $column['timeline'] => Columns::timeline('2027-01-01', '2027-01-31'),
            $column['people'] => Columns::people([$me]),
            $column['link'] => Columns::link('https://laravel.com', 'Laravel'),
            $column['email'] => Columns::email('ceo@acme.test', 'CEO'),
            $column['phone'] => Columns::phone('+12025550169', 'us'),
            $column['long_text'] => Columns::longText("Line one\nLine two"),
            $column['checkbox'] => Columns::checkbox(true),
            $column['numbers'] => 42.5,
            $column['text'] => 'Plain text',
            $column['rating'] => Columns::rating(4),
            $column['country'] => Columns::country('in', 'India'),
        ], createLabelsIfMissing: true);

        $this->assertSame('Acme', $item->name);
        $this->assertSame('Done', $item->text($column['status']));
        $this->assertSame('Hot, Enterprise', $item->text($column['dropdown']));
        $this->assertSame('2027-01-15', $item->value($column['date'])->value['date']);
        $this->assertSame(['from' => '2027-01-01', 'to' => '2027-01-31'], $item->value($column['timeline'])->value);
        $this->assertSame([['id' => $me, 'kind' => 'person']], $item->value($column['people'])->value['personsAndTeams']);
        $this->assertSame('https://laravel.com', $item->value($column['link'])->value['url']);
        $this->assertSame('ceo@acme.test', $item->value($column['email'])->value['email']);
        $this->assertSame(['phone' => '+12025550169', 'countryShortName' => 'US'], $item->value($column['phone'])->value);
        $this->assertSame("Line one\nLine two", $item->text($column['long_text']));
        $this->assertTrue($item->value($column['checkbox'])->value['checked']);
        $this->assertSame('42.5', $item->text($column['numbers']));
        $this->assertSame('Plain text', $item->text($column['text']));
        $this->assertSame(4, $item->value($column['rating'])->value['rating']);
        $this->assertSame('IN', $item->value($column['country'])->value['countryCode']);
    }

    public function test_updating_moving_archiving_and_deleting_an_item(): void
    {
        $boardId = $this->createBoard();
        $status = $this->createColumn($boardId, 'status');
        $date = $this->createColumn($boardId, 'date');
        $text = $this->createColumn($boardId, 'text');

        $item = Monday::items()->create($boardId, 'Acme', [$status => Columns::status('Done'), $text => 'Note']);

        // 10:30 in India is 05:00 UTC.
        $updated = Monday::items()->update($boardId, $item->id, [
            $status => Columns::status(0),
            $date => Columns::dateTime(CarbonImmutable::parse('2027-01-15 10:30', 'Asia/Kolkata')),
            $text => Columns::clear(),
        ]);

        $this->assertSame('Working on it', $updated->text($status));
        $this->assertSame(['2027-01-15', '05:00:00'], [$updated->value($date)->value['date'], $updated->value($date)->value['time']]);
        $this->assertSame('', $updated->text($text));

        $this->assertSame('Acme Inc.', Monday::items()->rename($boardId, $item->id, 'Acme Inc.')->name);

        $won = Monday::query(
            'mutation ($board: ID!) { create_group (board_id: $board, group_name: "Won") { id } }',
            ['board' => $boardId],
        )['create_group']['id'];
        $this->assertSame('Won', Monday::items()->move($item->id, $won)->group->title);

        Monday::items()->archive($item->id);
        $this->assertSame('archived', Monday::items()->find($item->id)->state);

        // A deleted item sits in monday.com's trash.
        Monday::items()->delete($item->id);
        $this->assertSame('deleted', Monday::items()->find($item->id)->state);
    }
}
