<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use KrrishHalder\LaravelMonday\Events\WebhookReceived;

class WebhookRouteTest extends TestCase
{
    /**
     * The create_item example from monday.com's docs.
     */
    private const CREATE_ITEM = [
        'userId' => 9603417,
        'originalTriggerUuid' => null,
        'boardId' => 1771812698,
        'pulseId' => 1772099344,
        'pulseName' => 'Create_item webhook',
        'groupId' => 'topics',
        'groupName' => 'Group Title',
        'groupColor' => '#579bfc',
        'isTopGroup' => true,
        'columnValues' => [],
        'app' => 'monday',
        'type' => 'create_pulse',
        'triggerTime' => '2021-10-11T09:07:28.210Z',
        'subscriptionId' => 73759690,
        'triggerUuid' => 'b5ed2e17c530f43668de130142445cba',
    ];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // The web middleware group encrypts cookies, like in a real app.
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    protected function defineWebRoutes($router): void
    {
        $router->mondayWebhooks();
    }

    public function test_it_answers_the_challenge(): void
    {
        Event::fake();

        $this->postJson('/monday/webhooks', ['challenge' => '3eZbrw1aBm2rZgRNFdxV2595E9CY3gmdALWMmHkvFXO7tYXAYM8P'])
            ->assertOk()
            ->assertExactJson(['challenge' => '3eZbrw1aBm2rZgRNFdxV2595E9CY3gmdALWMmHkvFXO7tYXAYM8P']);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function test_it_dispatches_an_event_for_each_webhook(): void
    {
        Event::fake();

        $this->postJson('/monday/webhooks', ['event' => self::CREATE_ITEM])->assertOk();

        Event::assertDispatched(WebhookReceived::class, function (WebhookReceived $event) {
            $this->assertSame(
                ['create_pulse', '1771812698', '1772099344', '9603417', '73759690', 'b5ed2e17c530f43668de130142445cba'],
                [$event->type, $event->boardId, $event->itemId, $event->userId, $event->subscriptionId, $event->triggerUuid],
            );
            $this->assertSame('2021-10-11 09:07:28', $event->triggeredAt->toDateTimeString());
            $this->assertSame('Group Title', $event->get('groupName'));
            $this->assertNull($event->claims);

            return true;
        });
    }

    public function test_column_changes_keep_their_values(): void
    {
        Event::fake();

        // The status example from monday.com's docs.
        $this->postJson('/monday/webhooks', ['event' => [
            'userId' => 9603417,
            'boardId' => 1771812698,
            'groupId' => 'topics',
            'pulseId' => 1771812728,
            'columnId' => 'status',
            'columnType' => 'color',
            'columnTitle' => 'Status',
            'value' => ['label' => ['index' => 3, 'text' => 'Done', 'style' => ['color' => '#0086c0']], 'post_id' => null],
            'previousValue' => null,
            'changedAt' => 1633943701.9457765,
            'isTopGroup' => true,
            'app' => 'monday',
            'type' => 'update_column_value',
            'triggerTime' => '2021-10-11T09:15:03.429Z',
            'subscriptionId' => 73760484,
            'triggerUuid' => '645fc8d8709d35718f1ae00ceded91e9',
        ]])->assertOk();

        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $event) => $event->type === 'update_column_value'
            && $event->get('columnId') === 'status'
            && $event->get('value.label.text') === 'Done'
            && $event->get('previousValue') === null);
    }

    public function test_a_request_without_an_event_is_rejected(): void
    {
        Event::fake();

        $this->postJson('/monday/webhooks', ['something' => 'else'])->assertStatus(400);

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function test_with_a_signing_secret_only_signed_requests_are_accepted(): void
    {
        Event::fake();
        config(['monday.webhooks.signing_secret' => 'signing-secret']);
        $claims = ['accountId' => 1825528, 'userId' => 4012689, 'aud' => 'https://app.test/monday/webhooks', 'exp' => time() + 300];

        $this->postJson('/monday/webhooks', ['event' => self::CREATE_ITEM])->assertStatus(401);
        $this->postJson('/monday/webhooks', ['event' => self::CREATE_ITEM], ['Authorization' => JwtTest::token($claims, 'wrong-secret')])->assertStatus(401);
        Event::assertNotDispatched(WebhookReceived::class);

        $this->postJson('/monday/webhooks', ['event' => self::CREATE_ITEM], ['Authorization' => JwtTest::token($claims, 'signing-secret')])->assertOk();
        $this->postJson('/monday/webhooks', ['event' => self::CREATE_ITEM], ['Authorization' => 'Bearer '.JwtTest::token($claims, 'signing-secret')])->assertOk();

        Event::assertDispatchedTimes(WebhookReceived::class, 2);
        Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $event) => $event->claims['accountId'] === 1825528);
    }

    public function test_the_challenge_is_answered_even_with_a_signing_secret(): void
    {
        config(['monday.webhooks.signing_secret' => 'signing-secret']);

        $this->postJson('/monday/webhooks', ['challenge' => 'abc'])->assertOk()->assertExactJson(['challenge' => 'abc']);
    }

    public function test_the_route_is_named_and_skips_the_csrf_check(): void
    {
        $route = Route::getRoutes()->getByName('monday.webhooks');

        $this->assertSame('monday/webhooks', $route->uri());
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('web', $route->middleware());

        // Starting the HTTP kernel loads the web group into the router.
        $this->app->make(HttpKernel::class);
        $router = $this->app->make(Router::class);
        $csrf = fn (string $class) => str_contains($class, 'Csrf') || str_contains($class, 'RequestForgery');

        $this->assertNotEmpty(array_filter($router->getMiddlewareGroups()['web'], $csrf), 'The web group should check CSRF tokens.');
        $this->assertEmpty(array_filter($router->gatherRouteMiddleware($route), $csrf));
    }

    public function test_the_uri_can_be_changed(): void
    {
        Event::fake();
        Route::mondayWebhooks('hooks/monday/a-long-random-string')->name('monday.webhooks.secret');

        $this->postJson('/hooks/monday/a-long-random-string', ['event' => self::CREATE_ITEM])->assertOk();

        Event::assertDispatched(WebhookReceived::class);
    }
}
