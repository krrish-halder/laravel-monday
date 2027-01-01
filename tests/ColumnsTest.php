<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Carbon\CarbonImmutable;
use KrrishHalder\LaravelMonday\Columns;
use PHPUnit\Framework\TestCase;

class ColumnsTest extends TestCase
{
    public function test_each_helper_builds_the_format_monday_expects(): void
    {
        $this->assertSame(['label' => 'Done'], Columns::status('Done'));
        $this->assertSame(['index' => 1], Columns::status(1));
        $this->assertSame(['labels' => ['Hot', 'Enterprise']], Columns::dropdown(['Hot', 'Enterprise']));
        $this->assertSame(['from' => '2027-01-01', 'to' => '2027-01-31'], Columns::timeline('2027-01-01', CarbonImmutable::parse('2027-01-31')));
        $this->assertSame(['personsAndTeams' => [['id' => 12, 'kind' => 'person'], ['id' => 34, 'kind' => 'team']]], Columns::people(['12'], [34]));
        $this->assertSame(['url' => 'https://laravel.com', 'text' => 'Laravel'], Columns::link('https://laravel.com', 'Laravel'));
        $this->assertSame(['url' => 'https://laravel.com', 'text' => 'https://laravel.com'], Columns::link('https://laravel.com'));
        $this->assertSame(['email' => 'ceo@acme.test', 'text' => 'ceo@acme.test'], Columns::email('ceo@acme.test'));
        $this->assertSame(['phone' => '+12025550169', 'countryShortName' => 'US'], Columns::phone('+12025550169', 'us'));
        $this->assertSame(['text' => "Line one\nLine two"], Columns::longText("Line one\nLine two"));
        $this->assertSame(['checked' => 'true'], Columns::checkbox(true));
        $this->assertNull(Columns::checkbox(false));
        $this->assertSame('42.5', Columns::number(42.5));
        $this->assertSame(['rating' => 4], Columns::rating(4));
        $this->assertSame(['countryCode' => 'IN', 'countryName' => 'India'], Columns::country('in', 'India'));
        $this->assertSame(['item_ids' => [11, 22]], Columns::connect(['11', 22]));
        $this->assertNull(Columns::clear());
    }

    public function test_a_date_keeps_the_day_it_was_given(): void
    {
        // 00:30 in India is still the previous day in UTC, but a date column has no time.
        $this->assertSame(['date' => '2027-01-15'], Columns::date(CarbonImmutable::parse('2027-01-15 00:30', 'Asia/Kolkata')));
        $this->assertSame(['date' => '2027-01-15'], Columns::date('2027-01-15'));
    }

    public function test_a_date_time_is_converted_to_utc(): void
    {
        $this->assertSame(
            ['date' => '2027-01-15', 'time' => '05:00:00'],
            Columns::dateTime(CarbonImmutable::parse('2027-01-15 10:30', 'Asia/Kolkata')),
        );
    }
}
