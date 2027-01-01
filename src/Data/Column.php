<?php

namespace KrrishHalder\LaravelMonday\Data;

use KrrishHalder\LaravelMonday\Support\Arr;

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

    /**
     * The labels you can pick on a status or dropdown column, keyed by label
     * ID, in the order monday.com shows them. Pass a status label's ID to
     * Columns::status(). Deactivated labels are left out, because monday.com
     * rejects them. Other column types have no labels.
     *
     * @return array<int, string>
     */
    public function labels(): array
    {
        return collect(Arr::rows($this->settings['labels'] ?? null))
            ->filter(fn (array $label) => isset($label['id'], $label['label']) && empty($label['is_deactivated']))
            ->sortBy(fn (array $label) => $label['index'] ?? 0)
            ->mapWithKeys(fn (array $label) => [(int) $label['id'] => (string) $label['label']])
            ->all();
    }
}
