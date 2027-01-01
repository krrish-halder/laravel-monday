<?php

namespace KrrishHalder\LaravelMonday\Data;

use KrrishHalder\LaravelMonday\Support\Arr;

/**
 * A team of people in the monday.com account.
 */
final readonly class Team
{
    /**
     * @param  list<string>  $userIds  The team's members.
     * @param  list<string>  $ownerIds
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $pictureUrl = null,
        public array $userIds = [],
        public array $ownerIds = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $ids = fn (string $key) => array_values(array_map(
            fn (array $user) => (string) $user['id'],
            array_filter(Arr::rows($data[$key] ?? null), fn (array $user) => isset($user['id'])),
        ));

        return new self(
            id: (string) $data['id'],
            name: (string) ($data['name'] ?? ''),
            pictureUrl: $data['picture_url'] ?? null,
            userIds: $ids('users'),
            ownerIds: $ids('owners'),
        );
    }
}
