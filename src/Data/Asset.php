<?php

namespace KrrishHalder\LaravelMonday\Data;

use Carbon\CarbonImmutable;

/**
 * A file uploaded to monday.com.
 */
final readonly class Asset
{
    /**
     * @param  string|null  $url  Opens the file for people signed in to the account.
     * @param  string|null  $publicUrl  Downloads the file without signing in. It expires after an hour.
     * @param  string|null  $extension  Such as ".pdf".
     * @param  int|null  $size  In bytes.
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $url = null,
        public ?string $publicUrl = null,
        public ?string $extension = null,
        public ?int $size = null,
        public ?string $uploadedById = null,
        public ?CarbonImmutable $createdAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            name: (string) ($data['name'] ?? ''),
            url: $data['url'] ?? null,
            publicUrl: $data['public_url'] ?? null,
            extension: $data['file_extension'] ?? null,
            size: isset($data['file_size']) ? (int) $data['file_size'] : null,
            uploadedById: isset($data['uploaded_by']['id']) ? (string) $data['uploaded_by']['id'] : null,
            createdAt: isset($data['created_at']) ? CarbonImmutable::parse($data['created_at']) : null,
        );
    }
}
