<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Testing\MondayFake;
use PHPUnit\Framework\ExpectationFailedException;

class MondayFakeTest extends TestCase
{
    public function test_queries_get_the_data_for_the_text_they_contain(): void
    {
        Http::fake();
        Monday::fake([
            'boards' => ['boards' => [['id' => '1', 'name' => 'Leads']]],
            'create_item' => fn (string $query, array $variables) => ['create_item' => ['id' => '99', 'name' => $variables['name']]],
        ]);

        $this->assertSame(['boards' => [['id' => '1', 'name' => 'Leads']]], Monday::query('query { boards { id name } }'));
        $this->assertSame(['create_item' => ['id' => '99', 'name' => 'Acme']], Monday::query('mutation ($name: String!) { create_item (board_id: 1, item_name: $name) { id name } }', ['name' => 'Acme']));
        $this->assertSame([], Monday::query('query { me { id } }'));

        Http::assertNothingSent();
    }

    public function test_a_closure_can_answer_every_query(): void
    {
        Monday::fake(fn (string $query, array $variables) => ['echo' => $variables]);

        $this->assertSame(['echo' => ['id' => 5]], Monday::query('query ($id: ID!) { items (ids: [$id]) { id } }', ['id' => 5]));
    }

    public function test_an_exception_response_is_thrown(): void
    {
        Monday::fake(['create_item' => new MondayException('Item name too long')]);

        $this->expectException(MondayException::class);
        $this->expectExceptionMessage('Item name too long');

        Monday::query('mutation { create_item (board_id: 1, item_name: "x") { id } }');
    }

    public function test_the_fake_replaces_the_client_in_the_container(): void
    {
        $fake = Monday::fake();

        $this->assertSame($fake, app(MondayClient::class));
        $this->assertInstanceOf(MondayFake::class, Monday::withToken('other-token'));
    }

    public function test_assertions(): void
    {
        $fake = Monday::fake();
        $fake->assertNothingSent();

        Monday::withToken('other-token')->query('mutation ($name: String!) { create_item (board_id: 1, item_name: $name) { id } }', ['name' => 'Acme']);

        $fake->assertSent();
        $fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'create_item') && $variables['name'] === 'Acme');
        $fake->assertNotSent(fn (string $query) => str_contains($query, 'delete_item'));
        $fake->assertSentCount(1);

        $this->expectException(ExpectationFailedException::class);
        $fake->assertSent(fn (string $query) => str_contains($query, 'delete_item'));
    }
}
