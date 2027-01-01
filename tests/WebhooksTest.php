<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Data\Webhook;
use KrrishHalder\LaravelMonday\Enums\WebhookEvent;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class WebhooksTest extends TestCase
{
    public function test_create_subscribes_a_url_to_a_board_event(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_webhook' => [
            'id' => '5', 'board_id' => 1, 'event' => 'change_specific_column_value', 'config' => '{"columnId":"status"}',
        ]]])]);

        $webhook = Monday::webhooks()->create(1, 'https://app.test/monday/webhooks', WebhookEvent::ChangeSpecificColumnValue, ['columnId' => 'status']);

        $this->assertInstanceOf(Webhook::class, $webhook);
        $this->assertSame(['5', '1', 'change_specific_column_value', ['columnId' => 'status']], [
            $webhook->id, $webhook->boardId, $webhook->event, $webhook->config,
        ]);

        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'board' => '1',
            'url' => 'https://app.test/monday/webhooks',
            'event' => 'change_specific_column_value',
            'config' => '{"columnId":"status"}',
        ] && str_contains($request['query'], 'create_webhook (board_id: $board'));
    }

    public function test_create_takes_the_event_as_a_string_and_leaves_out_an_empty_config(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['create_webhook' => ['id' => '5', 'board_id' => '1', 'event' => 'create_item', 'config' => null]]])]);

        $this->assertSame([], Monday::webhooks()->create('1', 'https://app.test/hook', 'create_item')->config);

        Http::assertSent(fn (Request $request) => $request['variables'] === ['board' => '1', 'url' => 'https://app.test/hook', 'event' => 'create_item']);
    }

    public function test_for_board_and_delete(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['webhooks' => [
                ['id' => '5', 'board_id' => '1', 'event' => 'create_item', 'config' => '{}'],
                ['id' => '6', 'board_id' => '1', 'event' => 'create_update', 'config' => null],
            ]]])
            ->push(['data' => ['delete_webhook' => ['id' => '5']]]);

        $this->assertSame(['create_item', 'create_update'], Monday::webhooks()->forBoard(1)->pluck('event')->all());
        Monday::webhooks()->delete(5);

        $recorded = Http::recorded();
        $this->assertSame(['board' => '1'], $recorded[0][0]['variables']);
        $this->assertSame(['id' => '5'], $recorded[1][0]['variables']);
        $this->assertStringContainsString('delete_webhook', $recorded[1][0]['query']);
    }

    public function test_a_url_that_does_not_answer_the_challenge_throws(): void
    {
        // What monday.com returns when it can't reach the URL.
        Http::fake(['api.monday.com/*' => Http::response(['errors' => [[
            'message' => 'notices.automation.create.webhooks.errors.communication',
            'extensions' => ['code' => 'InvalidArgumentException'],
        ]]])]);

        $this->expectException(MondayException::class);

        Monday::webhooks()->create(1, 'https://unreachable.test/hook', WebhookEvent::CreateItem);
    }
}
