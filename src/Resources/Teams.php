<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\Collection;
use KrrishHalder\LaravelMonday\Data\Team;
use KrrishHalder\LaravelMonday\MondayClient;
use KrrishHalder\LaravelMonday\Support\Arr;

final class Teams
{
    public const FIELDS = 'id name picture_url users { id } owners { id }';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * The account's teams, with the IDs of their members and owners.
     *
     * @param  array<int|string>  $ids  Only these teams.
     * @return Collection<int, Team>
     */
    public function list(array $ids = []): Collection
    {
        $data = $this->client->query(
            'query ($ids: [ID!]) { teams (ids: $ids) { '.self::FIELDS.' } }',
            $ids === [] ? [] : ['ids' => array_values(array_map('strval', $ids))],
        );

        return collect(Arr::rows($data['teams'] ?? null))->map(fn (array $team) => Team::fromArray($team))->values();
    }

    /**
     * The team with this ID, or null if there's no such team.
     */
    public function find(int|string $id): ?Team
    {
        return $this->list([$id])->first();
    }
}
