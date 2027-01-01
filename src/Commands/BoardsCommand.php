<?php

namespace KrrishHalder\LaravelMonday\Commands;

use Illuminate\Console\Command;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;

class BoardsCommand extends Command
{
    protected $signature = 'monday:boards
                            {--limit=50 : How many boards to show}
                            {--page=1 : Which page of boards to show}';

    protected $description = 'List the monday.com boards your token can see, with their IDs';

    public function handle(MondayClient $monday): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = filter_var($this->option('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limit === false || $page === false) {
            $this->components->error('--limit and --page must be whole numbers of 1 or more.');

            return self::FAILURE;
        }

        try {
            $boards = $monday->boards()->list(limit: $limit, page: $page);
        } catch (MondayException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($boards->isEmpty()) {
            $this->components->info($page === 1 ? 'Your token can\'t see any boards.' : "There are no boards on page {$page}.");

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Type', 'Kind', 'Items'],
            $boards->map(fn (Board $board) => [$board->id, $board->name, $board->type, $board->kind, $board->itemsCount])->all(),
        );

        if ($boards->count() === $limit) {
            $this->line('There may be more boards. To see them, add --page='.($page + 1).'.');
        }

        return self::SUCCESS;
    }
}
