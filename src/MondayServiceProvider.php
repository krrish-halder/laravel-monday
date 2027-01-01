<?php

namespace KrrishHalder\LaravelMonday;

use Illuminate\Support\ServiceProvider;
use KrrishHalder\LaravelMonday\Commands\BoardCommand;
use KrrishHalder\LaravelMonday\Commands\BoardsCommand;

class MondayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/monday.php', 'monday');

        $this->app->singleton(MondayClient::class, fn ($app) => MondayClient::fromConfig($app['config']['monday']));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/monday.php' => config_path('monday.php'),
            ], 'monday-config');

            $this->commands([BoardsCommand::class, BoardCommand::class]);
        }
    }
}
