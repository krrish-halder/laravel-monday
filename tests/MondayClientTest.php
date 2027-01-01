<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Carbon\CarbonInterval;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\MondayClient;

class MondayClientTest extends TestCase
{
    public function test_it_sends_the_query_with_the_token_and_api_version(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['me' => ['id' => '1']]])]);

        $data = Monday::query('query { me { id } }');

        $this->assertSame(['me' => ['id' => '1']], $data);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.monday.com/v2'
            && $request->header('Authorization') === ['test-token']
            && $request->header('API-Version') === ['2026-10']
            && $request->header('Content-Type') === ['application/json']
            && $request->data() === ['query' => 'query { me { id } }']);
    }

    public function test_it_sends_variables(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['boards' => []]])]);

        Monday::query('query ($ids: [ID!]) { boards (ids: $ids) { name } }', ['ids' => [123]]);

        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => [123]]);
    }

    public function test_the_api_version_comes_from_the_config(): void
    {
        config(['monday.api_version' => '2027-01']);
        Http::fake(['api.monday.com/*' => Http::response(['data' => []])]);

        app(MondayClient::class)->query('query { me { id } }');

        Http::assertSent(fn (Request $request) => $request->header('API-Version') === ['2027-01']);
    }

    public function test_errors_in_a_200_response_throw_an_exception(): void
    {
        Http::fake(['api.monday.com/*' => Http::response([
            'data' => ['me' => ['id' => '1']],
            'errors' => [
                ['message' => 'Incorrect column value formatting', 'extensions' => ['code' => 'ColumnValueException']],
                ['message' => 'Photo unavailable.', 'extensions' => ['code' => 'ASSET_UNAVAILABLE']],
            ],
        ])]);

        try {
            Monday::query('mutation { change_column_value (board_id: 1, item_id: 2, column_id: "status", value: "x") { id } }');
            $this->fail('No exception was thrown.');
        } catch (MondayException $e) {
            $this->assertSame('Incorrect column value formatting (and 1 more error)', $e->getMessage());
            $this->assertSame('ColumnValueException', $e->errorCode());
            $this->assertCount(2, $e->errors);
            $this->assertSame(['me' => ['id' => '1']], $e->data());
        }
    }

    public function test_http_errors_throw_an_exception(): void
    {
        Http::fake(['api.monday.com/*' => Http::response('<html>Internal Server Error</html>', 500)]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage('monday.com returned HTTP 500.');
        $this->expectExceptionCode(500);

        Monday::query('query { me { id } }');
    }

    public function test_a_missing_token_throws_before_sending_anything(): void
    {
        config(['monday.token' => null]);
        Http::fake();

        try {
            app(MondayClient::class)->query('query { me { id } }');
            $this->fail('No exception was thrown.');
        } catch (MondayException $e) {
            $this->assertStringContainsString('MONDAY_API_TOKEN', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_rate_limited_requests_are_retried_after_the_retry_after_header(): void
    {
        Sleep::fake();
        Http::fakeSequence('api.monday.com/*')
            ->push(['errors' => [['message' => 'Complexity budget exhausted', 'extensions' => ['code' => 'COMPLEXITY_BUDGET_EXHAUSTED']]]], 429, ['Retry-After' => '2'])
            ->push(['data' => ['me' => ['id' => '1']]]);

        $this->assertSame(['me' => ['id' => '1']], Monday::query('query { me { id } }'));

        Http::assertSentCount(2);
        Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 2);
    }

    public function test_long_waits_and_the_daily_limit_are_not_retried(): void
    {
        Sleep::fake();
        Http::fakeSequence('api.monday.com/*')
            ->push(['errors' => [['message' => 'Rate limit exceeded']]], 429, ['Retry-After' => '3600'])
            ->push(['errors' => [['message' => 'Daily limit exceeded', 'extensions' => ['code' => 'DAILY_LIMIT_EXCEEDED']]]], 429, ['Retry-After' => '5']);

        foreach (['Rate limit exceeded', 'Daily limit exceeded'] as $message) {
            try {
                Monday::query('query { me { id } }');
                $this->fail('No exception was thrown.');
            } catch (MondayException $e) {
                $this->assertSame($message, $e->getMessage());
                $this->assertSame(429, $e->getCode());
            }
        }

        Http::assertSentCount(2);
        Sleep::assertNeverSlept();
    }

    public function test_with_token_sends_another_token_without_changing_the_client(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => []])]);

        Monday::withToken('other-token')->query('query { me { id } }');
        Monday::query('query { me { id } }');

        $tokens = Http::recorded()->map(fn (array $pair) => $pair[0]->header('Authorization')[0])->all();
        $this->assertSame(['other-token', 'test-token'], $tokens);
    }
}
