<?php

namespace KrrishHalder\LaravelMonday\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\Facades\Monday;
use KrrishHalder\LaravelMonday\MondayClient;

class BoardCommandsTest extends TestCase
{
    private const BOARD = [
        'id' => '1234567890',
        'name' => 'Leads',
        'state' => 'active',
        'board_kind' => 'public',
        'type' => 'board',
        'url' => 'https://acme.monday.com/boards/1234567890',
        'groups' => [
            ['id' => 'topics', 'title' => 'New leads'],
            ['id' => 'group_won', 'title' => 'Won'],
        ],
        'columns' => [
            ['id' => 'name', 'title' => 'Name', 'type' => 'name', 'settings' => []],
            ['id' => 'status', 'title' => 'Stage', 'type' => 'status', 'settings' => ['labels' => [
                ['id' => 0, 'label' => 'Working on it', 'index' => 1, 'is_deactivated' => false],
                ['id' => 1, 'label' => 'Qualified', 'index' => 2, 'is_deactivated' => false],
                ['id' => 2, 'label' => 'Lost', 'index' => 3, 'is_deactivated' => true],
                ['id' => 3, 'label' => 'New', 'index' => 0, 'is_deactivated' => false],
            ]]],
            ['id' => 'dropdown_1', 'title' => 'Tags', 'type' => 'dropdown', 'settings' => ['labels' => [
                ['id' => 1, 'label' => 'Hot', 'is_deactivated' => false],
            ]]],
            ['id' => 'text', 'title' => 'Notes', 'type' => 'text', 'settings' => []],
        ],
    ];

    public function test_boards_lists_the_boards_with_their_ids(): void
    {
        $fake = Monday::fake(['boards' => ['boards' => [
            ['id' => '1', 'name' => 'Leads', 'board_kind' => 'public', 'type' => 'board', 'items_count' => 12],
            ['id' => '2', 'name' => 'Subitems of Leads', 'board_kind' => 'public', 'type' => 'sub_items_board', 'items_count' => 3],
        ]]]);

        $this->assertSame(0, Artisan::call('monday:boards'));
        $this->assertSame(<<<'TXT'
            +----+-------------------+-----------------+--------+-------+
            | ID | Name              | Type            | Kind   | Items |
            +----+-------------------+-----------------+--------+-------+
            | 1  | Leads             | board           | public | 12    |
            | 2  | Subitems of Leads | sub_items_board | public | 3     |
            +----+-------------------+-----------------+--------+-------+

            TXT, Artisan::output());

        $fake->assertSent(fn (string $query, array $variables) => $variables === ['limit' => 50, 'page' => 1]);
    }

    public function test_boards_pages_through_the_boards(): void
    {
        $fake = Monday::fake(['boards' => ['boards' => [
            ['id' => '1', 'name' => 'Leads'],
            ['id' => '2', 'name' => 'Deals'],
        ]]]);

        $this->artisan('monday:boards', ['--limit' => 2, '--page' => 3])
            ->expectsOutputToContain('There may be more boards. To see them, add --page=4.')
            ->assertSuccessful();

        $fake->assertSent(fn (string $query, array $variables) => $variables === ['limit' => 2, 'page' => 3]);
    }

    public function test_boards_says_when_there_are_none(): void
    {
        Monday::fake(['boards' => ['boards' => []]]);

        $this->artisan('monday:boards')
            ->expectsOutputToContain('Your token can\'t see any boards.')
            ->assertSuccessful();

        $this->artisan('monday:boards', ['--page' => 2])
            ->expectsOutputToContain('There are no boards on page 2.')
            ->assertSuccessful();
    }

    public function test_boards_rejects_a_bad_limit_or_page(): void
    {
        $fake = Monday::fake();

        $this->artisan('monday:boards', ['--limit' => 0])
            ->expectsOutputToContain('--limit and --page must be whole numbers of 1 or more.')
            ->assertFailed();

        $this->artisan('monday:boards', ['--page' => 'two'])->assertFailed();

        $fake->assertNothingSent();
    }

    public function test_board_shows_the_groups_columns_and_labels(): void
    {
        $fake = Monday::fake(['boards' => ['boards' => [self::BOARD]]]);

        $this->assertSame(0, Artisan::call('monday:board', ['board' => '1234567890']));

        // Labels are in the order monday.com shows them, without deactivated
        // ones, and only for columns that have labels.
        $this->assertSame(<<<'TXT'

            Leads (1234567890)
            https://acme.monday.com/boards/1234567890

            Groups
            +-----------+-----------+
            | ID        | Title     |
            +-----------+-----------+
            | topics    | New leads |
            | group_won | Won       |
            +-----------+-----------+

            Columns
            +------------+-------+----------+
            | ID         | Title | Type     |
            +------------+-------+----------+
            | name       | Name  | name     |
            | status     | Stage | status   |
            | dropdown_1 | Tags  | dropdown |
            | text       | Notes | text     |
            +------------+-------+----------+

            Labels of Stage (status)
            +----+---------------+
            | ID | Label         |
            +----+---------------+
            | 3  | New           |
            | 0  | Working on it |
            | 1  | Qualified     |
            +----+---------------+

            Labels of Tags (dropdown_1)
            +----+-------+
            | ID | Label |
            +----+-------+
            | 1  | Hot   |
            +----+-------+

            TXT, Artisan::output());

        $fake->assertSent(fn (string $query, array $variables) => $variables === ['ids' => ['1234567890']]
            && str_contains($query, 'columns {'));
    }

    public function test_board_escapes_names_that_look_like_console_styles(): void
    {
        Monday::fake(['boards' => ['boards' => [['id' => '1', 'name' => '<error>Leads</error>', 'columns' => [
            ['id' => 'status', 'title' => '<info>Stage</info>', 'type' => 'status', 'settings' => ['labels' => [['id' => 1, 'label' => 'Done']]]],
        ]]]]]);

        Artisan::call('monday:board', ['board' => '1']);
        $output = Artisan::output();

        $this->assertStringContainsString('<error>Leads</error> (1)', $output);
        $this->assertStringContainsString('Labels of <info>Stage</info> (status)', $output);
    }

    public function test_board_fails_when_the_board_does_not_exist(): void
    {
        Monday::fake(['boards' => ['boards' => []]]);

        $this->artisan('monday:board', ['board' => '404'])
            ->expectsOutputToContain('Board 404 doesn\'t exist, or your token can\'t see it.')
            ->assertFailed();
    }

    public function test_board_rejects_an_id_that_is_not_a_number(): void
    {
        $fake = Monday::fake();

        $this->artisan('monday:board', ['board' => 'leads'])
            ->expectsOutputToContain('The board ID is the number in the board\'s URL')
            ->assertFailed();

        $fake->assertNothingSent();
    }

    public function test_commands_show_monday_errors(): void
    {
        Monday::fake(['boards' => new MondayException('Not Authenticated')]);

        $this->artisan('monday:boards')->expectsOutputToContain('Not Authenticated')->assertFailed();
        $this->artisan('monday:board', ['board' => '1'])->expectsOutputToContain('Not Authenticated')->assertFailed();
    }

    public function test_commands_say_how_to_set_a_missing_token(): void
    {
        Http::fake();
        config(['monday.token' => null]);
        $this->app->forgetInstance(MondayClient::class);

        $this->artisan('monday:boards')
            ->expectsOutputToContain('Add MONDAY_API_TOKEN to your .env file.')
            ->assertFailed();

        Http::assertNothingSent();
    }
}
