<?php

namespace KrrishHalder\LaravelMonday\Resources;

use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Update;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;

final class Updates
{
    public const REPLY_FIELDS = 'id body text_body creator_id creator { id name } created_at updated_at assets { '.Files::FIELDS.' }';

    public const FIELDS = 'item_id '.self::REPLY_FIELDS.' replies { '.self::REPLY_FIELDS.' }';

    public function __construct(private readonly MondayClient $client) {}

    /**
     * Post an update on an item. The body is HTML: monday.com removes unsafe
     * tags such as <script>, but other tags still render, so escape text from
     * your users with e() to show it as they typed it.
     *
     * @param  array<int|string>  $mentionUserIds  People to mention and notify.
     * @param  array<int|string>  $mentionTeamIds  Teams to mention and notify.
     */
    public function create(int|string $itemId, string $body, array $mentionUserIds = [], array $mentionTeamIds = []): Update
    {
        return $this->mutation(
            'create_update',
            'mutation ($item: ID!, $body: String!, $mentions: [UpdateMention]) {
                create_update (item_id: $item, body: $body, mentions_list: $mentions) { '.self::FIELDS.' }
            }',
            array_filter([
                'item' => (string) $itemId,
                'body' => $body,
                'mentions' => $this->mentions($mentionUserIds, $mentionTeamIds),
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * Reply to an update. The body is HTML, as in create().
     *
     * @param  array<int|string>  $mentionUserIds  People to mention and notify.
     * @param  array<int|string>  $mentionTeamIds  Teams to mention and notify.
     */
    public function reply(int|string $updateId, string $body, array $mentionUserIds = [], array $mentionTeamIds = []): Update
    {
        return $this->mutation(
            'create_update',
            'mutation ($parent: ID!, $body: String!, $mentions: [UpdateMention]) {
                create_update (parent_id: $parent, body: $body, mentions_list: $mentions) { '.self::FIELDS.' }
            }',
            array_filter([
                'parent' => (string) $updateId,
                'body' => $body,
                'mentions' => $this->mentions($mentionUserIds, $mentionTeamIds),
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * Replace the body of an update or a reply.
     */
    public function edit(int|string $updateId, string $body): Update
    {
        return $this->mutation(
            'edit_update',
            'mutation ($id: ID!, $body: String!) { edit_update (id: $id, body: $body) { '.self::FIELDS.' } }',
            ['id' => (string) $updateId, 'body' => $body],
        );
    }

    /**
     * Delete an update or a reply. Deleting an update deletes its replies too.
     */
    public function delete(int|string $updateId): void
    {
        $this->client->query(
            'mutation ($id: ID!) { delete_update (id: $id) { id } }',
            ['id' => (string) $updateId],
        );
    }

    /**
     * The update with this ID and its replies, or null if there's no such
     * update or you can't see it. Replies can't be found by their own ID;
     * they come with their update.
     */
    public function find(int|string $id): ?Update
    {
        $data = $this->client->query(
            'query ($ids: [ID!]) { updates (ids: $ids) { '.self::FIELDS.' } }',
            ['ids' => [(string) $id]],
        );

        $update = $data['updates'][0] ?? null;

        return is_array($update) ? Update::fromArray($update) : null;
    }

    /**
     * Every update on an item, newest first, with their replies. Pages of
     * $perPage updates are only fetched as you loop through them.
     *
     * @param  int  $perPage  1 to 100 updates per request.
     * @return LazyCollection<int, Update>
     */
    public function forItem(int|string $itemId, int $perPage = 100): LazyCollection
    {
        if ($perPage < 1 || $perPage > 100) {
            throw new InvalidArgumentException("Pass 1 to 100 updates per page, not {$perPage}.");
        }

        return LazyCollection::make(function () use ($itemId, $perPage) {
            $previousFirstId = null;

            for ($page = 1; ; $page++) {
                $updates = $this->client->query(
                    'query ($ids: [ID!], $limit: Int!, $page: Int!) {
                        items (ids: $ids) { updates (limit: $limit, page: $page) { '.self::FIELDS.' } }
                    }',
                    ['ids' => [(string) $itemId], 'limit' => $perPage, 'page' => $page],
                )['items'][0]['updates'] ?? [];

                // Guards against a fake that answers every page with the same updates.
                if ($updates === [] || ($updates[0]['id'] ?? null) === $previousFirstId) {
                    return;
                }

                foreach ($updates as $update) {
                    yield Update::fromArray($update);
                }

                if (count($updates) < $perPage) {
                    return;
                }

                $previousFirstId = $updates[0]['id'] ?? null;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function mutation(string $name, string $mutation, array $variables): Update
    {
        $update = $this->client->query($mutation, $variables)[$name] ?? null;

        if (! is_array($update)) {
            throw new MondayException("monday.com returned no update for {$name}.");
        }

        return Update::fromArray($update);
    }

    /**
     * @param  array<int|string>  $userIds
     * @param  array<int|string>  $teamIds
     * @return list<array{id: string, type: string}>|null
     */
    private function mentions(array $userIds, array $teamIds): ?array
    {
        $mentions = [
            ...array_map(fn (int|string $id) => ['id' => (string) $id, 'type' => 'User'], array_values($userIds)),
            ...array_map(fn (int|string $id) => ['id' => (string) $id, 'type' => 'Team'], array_values($teamIds)),
        ];

        return $mentions === [] ? null : $mentions;
    }
}
