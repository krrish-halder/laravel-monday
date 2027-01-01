<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Data\Team;
use KrrishHalder\LaravelMonday\Data\User;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;

class UsersAndTeamsTest extends TestCase
{
    public function test_me_returns_the_token_owner(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['me' => self::user()]])]);

        $me = Monday::users()->me();

        $this->assertInstanceOf(User::class, $me);
        $this->assertSame(
            ['7', 'Jane Doe', 'jane@acme.test', 'Sales lead', 'admin', 'ACTIVE', 'Asia/Kolkata', 'https://cdn.example.com/jane.png', ['3', '4']],
            [$me->id, $me->name, $me->email, $me->title, $me->kind, $me->status, $me->timezone, $me->photoUrl, $me->teamIds],
        );
        $this->assertSame('2026-05-01 10:00:00', $me->createdAt->toDateTimeString());
        // monday.com sends empty strings for fields that aren't filled in.
        $this->assertNull($me->phone);

        Http::assertSent(fn (Request $request) => str_contains($request['query'], 'me {'));
    }

    public function test_list_filters_the_users(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['users' => [self::user(), self::user('8', 'Sam Lee')]]])]);

        $users = Monday::users()->list(ids: [7, '8'], emails: ['jane@acme.test'], name: 'Ja', limit: 10, page: 2);

        $this->assertSame(['Jane Doe', 'Sam Lee'], $users->pluck('name')->all());
        Http::assertSent(fn (Request $request) => $request['variables'] === [
            'ids' => ['7', '8'],
            'emails' => ['jane@acme.test'],
            'name' => 'Ja',
            'limit' => 10,
            'page' => 2,
        ]);
    }

    public function test_find_and_find_by_email(): void
    {
        Http::fakeSequence('api.monday.com/*')
            ->push(['data' => ['users' => [self::user()]]])
            ->push(['data' => ['users' => []]])
            ->push(['data' => ['users' => [self::user()]]]);

        $this->assertSame('Jane Doe', Monday::users()->find(7)->name);
        $this->assertNull(Monday::users()->find(404));
        $this->assertSame('7', Monday::users()->findByEmail('jane@acme.test')->id);

        $recorded = Http::recorded();
        $this->assertSame(['ids' => ['7'], 'limit' => 1, 'page' => 1], $recorded[0][0]['variables']);
        $this->assertSame(['emails' => ['jane@acme.test'], 'limit' => 1, 'page' => 1], $recorded[2][0]['variables']);
    }

    public function test_a_missing_me_throws(): void
    {
        Monday::fake(['me {' => ['me' => null]]);

        $this->expectException(MondayException::class);

        Monday::users()->me();
    }

    public function test_teams_have_their_member_and_owner_ids(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['teams' => [[
            'id' => '3',
            'name' => 'Sales',
            'picture_url' => 'https://cdn.example.com/team.png',
            'users' => [['id' => 7], ['id' => 8]],
            'owners' => [['id' => 7]],
        ]]]])]);

        $team = Monday::teams()->find(3);

        $this->assertInstanceOf(Team::class, $team);
        $this->assertSame(['3', 'Sales', 'https://cdn.example.com/team.png', ['7', '8'], ['7']], [
            $team->id, $team->name, $team->pictureUrl, $team->userIds, $team->ownerIds,
        ]);
        Http::assertSent(fn (Request $request) => $request['variables'] === ['ids' => ['3']]);
    }

    public function test_list_returns_every_team_when_no_ids_are_given(): void
    {
        Http::fake(['api.monday.com/*' => Http::response(['data' => ['teams' => []]])]);

        $this->assertTrue(Monday::teams()->list()->isEmpty());

        Http::assertSent(fn (Request $request) => ! isset($request['variables']));
    }

    /**
     * @return array<string, mixed>
     */
    private static function user(string $id = '7', string $name = 'Jane Doe'): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'email' => 'jane@acme.test',
            'title' => 'Sales lead',
            'kind' => 'admin',
            'status' => 'ACTIVE',
            'phone' => '',
            'time_zone_identifier' => 'Asia/Kolkata',
            'url' => "https://acme.monday.com/users/{$id}",
            'created_at' => '2026-05-01T10:00:00.000Z',
            'photo_url' => ['original' => 'https://cdn.example.com/jane.png'],
            'teams' => [['id' => 3], ['id' => '4']],
        ];
    }
}
