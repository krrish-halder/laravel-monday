<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Illuminate\Support\Str;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class UsersAndTeamsTest extends LiveTestCase
{
    public function test_users(): void
    {
        $me = Monday::users()->me();

        $this->assertNotSame('', $me->name);
        $this->assertSame('ACTIVE', $me->status);
        $this->assertSame($me->id, Monday::users()->find($me->id)->id);
        $this->assertNull(Monday::users()->find(1));

        // Email addresses match whatever their case.
        $this->assertSame($me->id, Monday::users()->findByEmail($me->email)->id);
        $this->assertSame($me->id, Monday::users()->findByEmail(strtoupper($me->email))->id);
        $this->assertNull(Monday::users()->findByEmail('nobody@example.invalid'));

        // The name filter matches the start of the name or of a word in it.
        $firstName = Str::before($me->name, ' ');
        $this->assertContains($me->id, Monday::users()->list(name: substr($firstName, 0, 3))->pluck('id')->all());
        $this->assertContains($me->id, Monday::users()->list()->pluck('id')->all());
    }

    public function test_teams(): void
    {
        $me = Monday::users()->me();
        $teamId = Monday::query(
            'mutation ($name: String!, $me: ID!) { create_team (input: { name: $name, subscriber_ids: [$me] }) { id } }',
            ['name' => 'laravel-monday test '.Str::random(6), 'me' => $me->id],
        )['create_team']['id'];

        try {
            $team = Monday::teams()->find($teamId);

            $this->assertSame([$me->id], $team->userIds);
            $this->assertContains($teamId, Monday::teams()->list()->pluck('id')->all());
            $this->assertContains($teamId, Monday::users()->me()->teamIds);
        } finally {
            Monday::query('mutation ($id: ID!) { delete_team (team_id: $id) { id } }', ['id' => $teamId]);
        }

        $this->assertNull(Monday::teams()->find($teamId));
    }
}
