<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Update;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class UpdatesTest extends TestCase
{
    public function test_find_returns_an_update_with_its_replies(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['updates' => [self::update('1', 'Hello <b>team</b>', replies: [
            ['id' => '2', 'body' => 'Thanks', 'text_body' => 'Thanks', 'creator_id' => '8', 'creator' => ['id' => '8', 'name' => 'Sam'], 'created_at' => '2027-01-02T09:00:00Z'],
        ])]]])]);

        $update = Monday::updates()->find(1);

        $this->assertInstanceOf(Update::class, $update);
        $this->assertSame(['1', '10', '<p>Hello <b>team</b></p>', 'Hello team', '7', 'Jane'], [
            $update->id, $update->itemId, $update->body, $update->text, $update->creatorId, $update->creatorName,
        ]);
        $this->assertSame('2027-01-01 10:00:00', $update->createdAt->toDateTimeString());

        // Replies don't include their item's ID, so they get their update's.
        $reply = $update->replies[0];
        $this->assertSame(['2', '10', 'Thanks', '8', 'Sam'], [$reply->id, $reply->itemId, $reply->text, $reply->creatorId, $reply->creatorName]);
        $this->assertTrue($reply->replies->isEmpty());

        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['1']]
            && str_contains($request['query'], 'updates (ids: $ids)')
            && str_contains($request['query'], 'replies {'));
    }

    public function test_find_returns_null_for_an_update_that_does_not_exist(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['updates' => []]])]);

        $this->assertNull(Monday::updates()->find(404));
    }

    public function test_for_item_fetches_every_page(): void
    {
        $fake = Monday::fake(fn (string $query, array $variables) => ['items' => [['updates' => match ($variables['page']) {
            1 => [self::update('5', 'Newest'), self::update('4', 'Older')],
            2 => [self::update('3', 'Oldest')],
        }]]]);

        $updates = Monday::updates()->forItem(10, perPage: 2)->all();

        $this->assertSame(['5', '4', '3'], array_map(fn (Update $update) => $update->id, $updates));
        $fake->assertSentCount(2);
        $fake->assertSent(fn (string $query, array $variables) => $variables === ['ids' => ['10'], 'limit' => 2, 'page' => 2]);
    }

    public function test_for_item_fetches_an_empty_page_when_the_last_page_is_full(): void
    {
        $fake = Monday::fake(fn (string $query, array $variables) => ['items' => [['updates' => match ($variables['page']) {
            1 => [self::update('2', 'Newest'), self::update('1', 'Oldest')],
            2 => [],
        }]]]);

        $this->assertCount(2, Monday::updates()->forItem(10, perPage: 2)->all());
        $fake->assertSentCount(2);
    }

    public function test_for_item_fetches_the_next_page_only_when_it_is_needed(): void
    {
        $fake = Monday::fake(fn () => ['items' => [['updates' => [self::update('2', 'Newest'), self::update('1', 'Oldest')]]]]);

        $this->assertSame('2', Monday::updates()->forItem(10, perPage: 2)->first()->id);
        $fake->assertSentCount(1);
    }

    public function test_for_item_is_empty_for_an_item_that_does_not_exist(): void
    {
        Monday::fake(['items' => ['items' => []]]);

        $this->assertSame([], Monday::updates()->forItem(404)->all());
    }

    public function test_for_item_stops_when_a_fake_repeats_the_same_page(): void
    {
        $fake = Monday::fake(['updates' => ['items' => [['updates' => [self::update('2', 'Newest'), self::update('1', 'Oldest')]]]]]);

        $this->assertCount(2, Monday::updates()->forItem(10, perPage: 2)->all());
        $fake->assertSentCount(2);
    }

    public function test_for_item_rejects_a_page_size_monday_does_not_allow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass 1 to 100 updates per page, not 101.');

        Monday::updates()->forItem(10, perPage: 101);
    }

    public function test_create_posts_an_update_with_mentions(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_update' => self::update('1', 'Please check this @Jane')]])]);

        $update = Monday::updates()->create(10, 'Please check this', mentionUserIds: [7], mentionTeamIds: ['3']);

        $this->assertSame('1', $update->id);
        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'item' => '10',
            'body' => 'Please check this',
            'mentions' => [['id' => '7', 'type' => 'User'], ['id' => '3', 'type' => 'Team']],
        ] && str_contains($request['query'], 'create_update (item_id: $item'));
    }

    public function test_create_leaves_out_mentions_you_do_not_pass(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_update' => self::update('1', 'Hello')]])]);

        Monday::updates()->create('10', 'Hello');

        Http::assertSent(fn (Request $request) => $request['variables'] === ['item' => '10', 'body' => 'Hello']);
    }

    public function test_reply_edit_and_delete(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['create_update' => self::update('2', 'Thanks @Jane')]])
            ->push(['data' => ['edit_update' => self::update('2', 'Thanks a lot')]])
            ->push(['data' => ['delete_update' => ['id' => '2']]]);

        $this->assertSame('2', Monday::updates()->reply(1, 'Thanks', mentionUserIds: [7])->id);
        $this->assertSame('Thanks a lot', Monday::updates()->edit(2, 'Thanks a lot')->text);
        Monday::updates()->delete(2);

        $recorded = Http::recorded();
        $this->assertSame(['parent' => '1', 'body' => 'Thanks', 'mentions' => [['id' => '7', 'type' => 'User']]], $recorded[0][0]['variables']);
        $this->assertStringContainsString('create_update (parent_id: $parent', $recorded[0][0]['query']);
        $this->assertSame(['id' => '2', 'body' => 'Thanks a lot'], $recorded[1][0]['variables']);
        $this->assertSame(['id' => '2'], $recorded[2][0]['variables']);
        $this->assertStringContainsString('delete_update', $recorded[2][0]['query']);
    }

    public function test_a_missing_update_in_the_response_throws(): void
    {
        Monday::fake(['create_update' => ['create_update' => null]]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage('monday.com returned no update for create_update.');

        Monday::updates()->create(10, 'Hello');
    }

    /**
     * @param  list<array<string, mixed>>  $replies
     * @return array<string, mixed>
     */
    private static function update(string $id, string $text, array $replies = []): array
    {
        return [
            'id' => $id,
            'item_id' => '10',
            'body' => "<p>{$text}</p>",
            'text_body' => strip_tags($text),
            'creator_id' => '7',
            'creator' => ['id' => '7', 'name' => 'Jane'],
            'created_at' => '2027-01-01T10:00:00Z',
            'updated_at' => '2027-01-01T10:00:00Z',
            'replies' => $replies,
        ];
    }
}
