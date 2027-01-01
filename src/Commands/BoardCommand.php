<?php

namespace KrrishHalder\LaravelMonday\Commands;

use Illuminate\Console\Command;
use KrrishHalder\LaravelMonday\Data\Column;
use KrrishHalder\LaravelMonday\Data\Group;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;
use KrrishHalder\LaravelMonday\MondayClient;
use Symfony\Component\Console\Formatter\OutputFormatter;

class BoardCommand extends Command
{
    protected $signature = 'monday:board
                            {board : The board ID, the number in the board\'s URL}';

    protected $description = 'Show the IDs of a monday.com board\'s groups, columns and labels';

    public function handle(MondayClient $monday): int
    {
        $id = $this->argument('board');

        if (! is_string($id) || ! ctype_digit($id)) {
            $this->components->error('The board ID is the number in the board\'s URL, such as 1234567890.');

            return self::FAILURE;
        }

        try {
            $board = $monday->boards()->find($id);
        } catch (MondayException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($board === null) {
            $this->components->error("Board {$id} doesn't exist, or your token can't see it.");

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('<options=bold>'.OutputFormatter::escape($board->name)."</> ({$board->id})");

        if ($board->url !== null) {
            $this->line($board->url);
        }

        $this->section('Groups');
        $this->table(['ID', 'Title'], $board->groups->map(fn (Group $group) => [$group->id, $group->title])->all());

        $this->section('Columns');
        $this->table(['ID', 'Title', 'Type'], $board->columns->map(fn (Column $column) => [$column->id, $column->title, $column->type])->all());

        foreach ($board->columns as $column) {
            $labels = $column->labels();

            if ($labels === []) {
                continue;
            }

            $this->section('Labels of '.OutputFormatter::escape($column->title)." ({$column->id})");
            $this->table(['ID', 'Label'], collect($labels)->map(fn (string $label, int $id) => [$id, $label])->values()->all());
        }

        return self::SUCCESS;
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("<options=bold>{$title}</>");
    }
}
