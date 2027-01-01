<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Data\User;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;

final class Users
{
    public const FIELDS = 'id name email title kind status phone time_zone_identifier url created_at photo_url { original } teams { id }';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * The user the API token belongs to.
     */
    public function me(): User
    {
        $me = $this->client->query('query { me { '.self::FIELDS.' } }')['me'] ?? null;

        if (! is_array($me)) {
            throw new MondayException('monday.com returned no user for me.');
        }

        return User::fromArray($me);
    }

    /**
     * One page of the account's users.
     *
     * @param  array<int|string>  $ids  Only these users.
     * @param  array<string>  $emails  Only the users with these email addresses.
     * @param  string|null  $name  Only the users whose name, or a word in it, starts with this.
     * @return Collection<int, User>
     */
    public function list(array $ids = [], array $emails = [], ?string $name = null, int $limit = 100, int $page = 1): Collection
    {
        $variables = array_filter([
            'ids' => array_values(array_map('strval', $ids)),
            'emails' => array_values($emails),
            'name' => $name,
            'limit' => $limit,
            'page' => $page,
        ], fn ($value) => $value !== null && $value !== []);

        $data = $this->client->query(
            'query ($ids: [ID!], $emails: [String!], $name: String, $limit: Int, $page: Int) {
                users (ids: $ids, emails: $emails, name: $name, limit: $limit, page: $page) { '.self::FIELDS.' }
            }',
            $variables,
        );

        return collect(Arr::rows($data['users'] ?? null))->map(fn (array $user) => User::fromArray($user))->values();
    }

    /**
     * The user with this ID, or null if there's no such user.
     */
    public function find(int|string $id): ?User
    {
        return $this->list(ids: [$id], limit: 1)->first();
    }

    /**
     * The user with this email address, or null if there's no such user.
     */
    public function findByEmail(string $email): ?User
    {
        return $this->list(emails: [$email], limit: 1)->first();
    }
}
