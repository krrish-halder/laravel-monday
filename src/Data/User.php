<?php

namespace KrrishHalder\LaravelMonday\Data;

use Carbon\CarbonImmutable;
use KrrishHalder\LaravelMonday\Support\Arr;

/**
 * A person in the monday.com account.
 */
final readonly class User
{
    /**
     * @param  string|null  $kind  Such as admin, member, guest or viewer.
     * @param  string|null  $status  ACTIVE, INACTIVE (deactivated) or PENDING (invited).
     * @param  string|null  $timezone  Such as "Asia/Kolkata".
     * @param  list<string>  $teamIds
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email = null,
        public ?string $title = null,
        public ?string $kind = null,
        public ?string $status = null,
        public ?string $phone = null,
        public ?string $photoUrl = null,
        public ?string $timezone = null,
        public ?string $url = null,
        public array $teamIds = [],
        public ?CarbonImmutable $createdAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $string = fn (string $key) => isset($data[$key]) && is_scalar($data[$key]) && $data[$key] !== '' ? (string) $data[$key] : null;

        return new self(
            id: (string) $data['id'],
            name: (string) ($data['name'] ?? ''),
            email: $string('email'),
            title: $string('title'),
            kind: $string('kind'),
            status: $string('status'),
            phone: $string('phone'),
            photoUrl: $data['photo_url']['original'] ?? null,
            timezone: $string('time_zone_identifier'),
            url: $string('url'),
            teamIds: array_values(array_map(
                fn (array $team) => (string) $team['id'],
                array_filter(Arr::rows($data['teams'] ?? null), fn (array $team) => isset($team['id'])),
            )),
            createdAt: isset($data['created_at']) && is_string($data['created_at']) ? CarbonImmutable::parse($data['created_at']) : null,
        );
    }
}
