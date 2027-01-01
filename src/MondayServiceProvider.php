<?php

namespace KrrishHalder\LaravelMonday;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use KrrishHalder\LaravelMonday\Commands\BoardCommand;
use KrrishHalder\LaravelMonday\Commands\BoardsCommand;
use KrrishHalder\LaravelMonday\Http\Controllers\WebhookController;

class MondayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/monday.php', 'monday');

        $this->app->singleton(MondayClient::class, fn ($app) => MondayClient::fromConfig($app['config']['monday']));
    }

    public function boot(): void
    {
        /*
         * Route::mondayWebhooks('monday/webhooks') in routes/web.php. monday.com
         * can't send a CSRF token, so the route skips that check: Laravel 12
         * uses ValidateCsrfToken, a VerifyCsrfToken, and Laravel 13 uses
         * PreventRequestForgery.
         */
        Router::macro('mondayWebhooks', function (string $uri = 'monday/webhooks'): Route {
            /** @var Router $this */
            return $this->post($uri, WebhookController::class)
                ->name('monday.webhooks')
                ->withoutMiddleware([VerifyCsrfToken::class, 'Illuminate\Foundation\Http\Middleware\PreventRequestForgery']);
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/monday.php' => config_path('monday.php'),
            ], 'monday-config');

            $this->commands([BoardsCommand::class, BoardCommand::class]);
        }
    }
}
