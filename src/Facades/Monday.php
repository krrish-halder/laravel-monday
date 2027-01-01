<?php

namespace KrrishHalder\LaravelMonday\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Testing\MondayFake;

/**
 * @method static array<string, mixed> query(string $query, array<string, mixed> $variables = [])
 * @method static \KrrishHalder\LaravelMonday\Resources\Boards boards()
 * @method static \KrrishHalder\LaravelMonday\Resources\Items items()
 * @method static \KrrishHalder\LaravelMonday\Resources\Updates updates()
 * @method static \KrrishHalder\LaravelMonday\Resources\Files files()
 * @method static \KrrishHalder\LaravelMonday\Resources\Webhooks webhooks()
 * @method static \KrrishHalder\LaravelMonday\Resources\Users users()
 * @method static \KrrishHalder\LaravelMonday\Resources\Teams teams()
 * @method static \KrrishHalder\LaravelMonday\Resources\Groups groups()
 * @method static \KrrishHalder\LaravelMonday\Resources\Columns columns()
 * @method static array<string, mixed> upload(string $query, array<string, mixed> $variables, mixed $file, string $name)
 * @method static \KrrishHalder\LaravelMonday\MondayClient withToken(string $token)
 * @method static \KrrishHalder\LaravelMonday\MondayClient withApiVersion(string $apiVersion)
 *
 * @see MondayClient
 */
class Monday extends Facade
{
    /**
     * Stop sending requests to monday.com and answer queries with fake data.
     *
     * @param  array<string, mixed>|Closure(string, array<string, mixed>): mixed  $responses
     */
    public static function fake(array|Closure $responses = []): MondayFake
    {
        static::swap($fake = new MondayFake($responses));

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return MondayClient::class;
    }
}
