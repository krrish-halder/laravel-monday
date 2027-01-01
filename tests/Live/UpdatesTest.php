<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use KrrishHalder\LaravelMonday\Data\Update;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class UpdatesTest extends LiveTestCase
{
    public function test_post_reply_read_edit_and_delete_updates(): void
    {
        $itemId = Monday::items()->create($this->createBoard(), 'Item with updates')->id;
        $me = Monday::query('query { me { id name } }')['me'];

        // monday.com removes unsafe tags, and keeps e() escaped text as typed.
        $first = Monday::updates()->create($itemId, '<p>Hello <b>team</b><script>alert(1)</script></p>');
        $this->assertSame('<p>Hello <b>team</b></p>', $first->body);
        $this->assertSame('Hello team', $first->text);
        $this->assertSame($itemId, $first->itemId);
        $this->assertSame((string) $me['id'], $first->creatorId);

        $second = Monday::updates()->create($itemId, e('Use <b> for bold'), mentionUserIds: [$me['id']]);
        $this->assertSame("Use <b> for bold @{$me['name']}", $second->text);

        $reply = Monday::updates()->reply($first->id, 'A reply');
        $this->assertSame($itemId, $reply->itemId);

        // Newest first, with replies, over more than one page.
        $updates = Monday::updates()->forItem($itemId, perPage: 1)->all();
        $this->assertSame([$second->id, $first->id], array_map(fn (Update $update) => $update->id, $updates));
        $this->assertSame([$reply->id], $updates[1]->replies->pluck('id')->all());

        $this->assertSame('Edited', Monday::updates()->edit($first->id, 'Edited')->text);
        $this->assertSame('Edited reply', Monday::updates()->edit($reply->id, 'Edited reply')->text);
        $this->assertSame('Edited reply', Monday::updates()->find($first->id)->replies[0]->text);

        // Replies can't be found by their own ID.
        $this->assertNull(Monday::updates()->find($reply->id));

        // Deleting an update deletes its replies too.
        Monday::updates()->delete($first->id);
        $this->assertNull(Monday::updates()->find($first->id));
        $this->assertSame([$second->id], Monday::updates()->forItem($itemId)->pluck('id')->all());
    }
}
