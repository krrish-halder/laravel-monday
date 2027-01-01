<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use Illuminate\Support\Facades\Artisan;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class BoardCommandsTest extends LiveTestCase
{
    public function test_the_commands_show_a_real_board(): void
    {
        $boardId = $this->createBoard();
        $statusId = $this->createColumn($boardId, 'status');

        // Boards come newest first, so the new board is on the first page.
        $this->assertSame(0, Artisan::call('monday:boards'));
        $this->assertStringContainsString($boardId, Artisan::output());

        $this->assertSame(0, Artisan::call('monday:board', ['board' => $boardId]));
        $output = Artisan::output();

        $this->assertStringContainsString("({$boardId})", $output);
        $this->assertStringContainsString("| {$statusId} ", $output);
        $this->assertStringContainsString('| 1  | Done', $output);

        // A new status column starts with these labels.
        $this->assertSame(
            [0 => 'Working on it', 1 => 'Done', 2 => 'Stuck'],
            Monday::boards()->find($boardId)->column($statusId)->labels(),
        );
    }
}
