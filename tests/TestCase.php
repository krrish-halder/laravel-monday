<?php

namespace KrrishHalder\LaravelMonday\Tests;

use KrrishHalder\LaravelMonday\MondayServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [MondayServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('monday.token', 'test-token');
    }
}
