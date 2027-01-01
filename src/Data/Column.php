<?php

namespace KrrishHalder\LaravelMonday\Data;

final readonly class Column
{
    /**
     * @param  array<string, mixed>  $settings  Such as a status column's labels.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $type,
        public ?string $description = null,
        public array $settings = [],
        public bool $archived = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $settings = $data['settings'] ?? [];

        return new self(
            id: (string) $data['id'],
            title: (string) ($data['title'] ?? ''),
            type: (string) ($data['type'] ?? ''),
            description: $data['description'] ?? null,
            settings: is_string($settings) ? (json_decode($settings, true) ?: []) : (array) $settings,
            archived: (bool) ($data['archived'] ?? false),
        );
    }
}
