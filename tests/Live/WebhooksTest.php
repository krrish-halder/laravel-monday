<?php

namespace KrrishHalder\LaravelMonday\Tests\Live;

use KrrishHalder\LaravelMonday\Enums\WebhookEvent;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;
use PHPUnit\Framework\Attributes\Group;

#[Group('live')]
class WebhooksTest extends LiveTestCase
{
    public function test_a_url_that_does_not_answer_the_challenge_is_refused(): void
    {
        $boardId = $this->createBoard();

        $this->assertTrue(Monday::webhooks()->forBoard($boardId)->isEmpty());

        try {
            Monday::webhooks()->create($boardId, 'https://example.com/monday/webhooks', WebhookEvent::CreateItem);
            $this->fail('monday.com should refuse a URL that does not answer the challenge.');
        } catch (MondayException $e) {
            $this->assertSame('InvalidArgumentException', $e->errorCode());
        }

        $this->assertTrue(Monday::webhooks()->forBoard($boardId)->isEmpty());
    }
}
