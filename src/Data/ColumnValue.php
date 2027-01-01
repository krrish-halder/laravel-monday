<?php

namespace KrrishHalder\LaravelMonday\Data;

/**
 * The value of one column on an item.
 */
final readonly class ColumnValue
{
    public function __construct(
        public string $id,
        public string $type,
        /** The value as monday.com shows it, such as "Working on it". */
        public ?string $text,
        /** The raw value, decoded from JSON, such as ['index' => 0]. */
        public mixed $value,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $value = $data['value'] ?? null;

        return new self(
            id: (string) $data['id'],
            type: (string) ($data['type'] ?? ''),
            text: isset($data['text']) ? (string) $data['text'] : null,
            value: is_string($value) ? json_decode($value, true) : $value,
        );
    }
}
