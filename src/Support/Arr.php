<?php

namespace KrrishHalder\LaravelMonday\Support;

/**
 * @internal
 */
final class Arr
{
    /**
     * The arrays in a list monday.com returned, such as a board's groups.
     * Anything that isn't an array is left out.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
