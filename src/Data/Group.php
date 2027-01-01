<?php

namespace KrrishHalder\LaravelMonday\Data;

final readonly class Group
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $color = null,
        public ?string $position = null,
        public bool $archived = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            title: (string) ($data['title'] ?? ''),
            color: $data['color'] ?? null,
            position: isset($data['position']) ? (string) $data['position'] : null,
            archived: (bool) ($data['archived'] ?? false),
        );
    }
}
