<?php

namespace KrrishHalder\LaravelMonday;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Builds column values in the format monday.com expects, for creating and
 * updating items. Pass them keyed by column ID:
 *
 *     ['status' => Columns::status('Done'), 'date4' => Columns::date(now())]
 *
 * See https://developer.monday.com/api-reference/reference/column-types-reference
 */
final class Columns
{
    /**
     * A status by its label, such as "Done", or by its label ID, which
     * `php artisan monday:board` and Column::labels() show.
     *
     * @return array{label: string}|array{index: int}
     */
    public static function status(string|int $labelOrIndex): array
    {
        return is_int($labelOrIndex) ? ['index' => $labelOrIndex] : ['label' => $labelOrIndex];
    }

    /**
     * Dropdown options by their labels.
     *
     * @param  array<string>  $labels
     * @return array{labels: list<string>}
     */
    public static function dropdown(array $labels): array
    {
        return ['labels' => array_values($labels)];
    }

    /**
     * A date without a time. The date is used as given, without timezone changes.
     *
     * @return array{date: string}
     */
    public static function date(DateTimeInterface|string $date): array
    {
        return ['date' => self::day($date)];
    }

    /**
     * A date and time. monday.com stores it in UTC and shows it in each user's
     * timezone, so it's converted to UTC first.
     *
     * @return array{date: string, time: string}
     */
    public static function dateTime(DateTimeInterface $dateTime): array
    {
        $utc = CarbonImmutable::instance($dateTime)->utc();

        return ['date' => $utc->format('Y-m-d'), 'time' => $utc->format('H:i:s')];
    }

    /**
     * @return array{from: string, to: string}
     */
    public static function timeline(DateTimeInterface|string $from, DateTimeInterface|string $to): array
    {
        return ['from' => self::day($from), 'to' => self::day($to)];
    }

    /**
     * People and teams, by their IDs.
     *
     * @param  array<int|string>  $personIds
     * @param  array<int|string>  $teamIds
     * @return array{personsAndTeams: list<array{id: int, kind: string}>}
     */
    public static function people(array $personIds, array $teamIds = []): array
    {
        $entry = fn (string $kind) => fn (int|string $id) => ['id' => (int) $id, 'kind' => $kind];

        return ['personsAndTeams' => [
            ...array_map($entry('person'), array_values($personIds)),
            ...array_map($entry('team'), array_values($teamIds)),
        ]];
    }

    /**
     * @return array{url: string, text: string}
     */
    public static function link(string $url, ?string $text = null): array
    {
        return ['url' => $url, 'text' => $text ?? $url];
    }

    /**
     * @return array{email: string, text: string}
     */
    public static function email(string $email, ?string $text = null): array
    {
        return ['email' => $email, 'text' => $text ?? $email];
    }

    /**
     * A phone number in international format, such as +12025550169, with
     * its two-letter country code, such as US.
     *
     * @return array{phone: string, countryShortName: string}
     */
    public static function phone(string $phone, string $countryCode): array
    {
        return ['phone' => $phone, 'countryShortName' => strtoupper($countryCode)];
    }

    /**
     * @return array{text: string}
     */
    public static function longText(string $text): array
    {
        return ['text' => $text];
    }

    /**
     * Unchecking clears the column, as monday.com does.
     *
     * @return array{checked: string}|null
     */
    public static function checkbox(bool $checked): ?array
    {
        return $checked ? ['checked' => 'true'] : null;
    }

    /**
     * monday.com expects numbers as strings.
     */
    public static function number(int|float $number): string
    {
        return (string) $number;
    }

    /**
     * @return array{rating: int}
     */
    public static function rating(int $rating): array
    {
        return ['rating' => $rating];
    }

    /**
     * A country by its two-letter code, such as US, and its name.
     *
     * @return array{countryCode: string, countryName: string}
     */
    public static function country(string $code, string $name): array
    {
        return ['countryCode' => strtoupper($code), 'countryName' => $name];
    }

    /**
     * Items on the boards a connect boards column links to.
     *
     * @param  array<int|string>  $itemIds
     * @return array{item_ids: list<int>}
     */
    public static function connect(array $itemIds): array
    {
        return ['item_ids' => array_map('intval', array_values($itemIds))];
    }

    /**
     * Empties any column.
     */
    public static function clear(): null
    {
        return null;
    }

    private static function day(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : CarbonImmutable::parse($date)->format('Y-m-d');
    }
}
