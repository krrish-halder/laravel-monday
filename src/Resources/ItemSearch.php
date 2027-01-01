<?php

namespace KrrishHalder\LaravelMonday\Resources;

use DateTimeInterface;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use KrrishHalder\LaravelMonday\Data\Board;
use KrrishHalder\LaravelMonday\Data\Column;
use KrrishHalder\LaravelMonday\Data\Item;
use KrrishHalder\LaravelMonday\Exceptions\MondayException;

/**
 * Finds a board's items by their column values. Columns can be named by ID
 * or title, and values are written the way monday.com shows them: status and
 * dropdown labels by name, dates as dates and people by user ID.
 */
final class ItemSearch
{
    private const SYMBOLS = [
        '=' => 'any_of',
        '!=' => 'not_any_of',
        '>' => 'greater_than',
        '>=' => 'greater_than_or_equals',
        '<' => 'lower_than',
        '<=' => 'lower_than_or_equal',
    ];

    private const OPERATORS = [
        'any_of', 'not_any_of', 'is_empty', 'is_not_empty', 'greater_than', 'greater_than_or_equals',
        'lower_than', 'lower_than_or_equal', 'between', 'contains_text', 'not_contains_text',
        'contains_terms', 'starts_with', 'ends_with', 'within_the_last', 'within_the_next',
    ];

    /**
     * @var list<array{column: string, operator: string, value: mixed}>
     */
    private array $wheres = [];

    /**
     * @var list<array{column: string, direction: string}>
     */
    private array $orders = [];

    private bool $matchAny = false;

    public function __construct(
        private readonly Items $items,
        private readonly Boards $boards,
        private readonly int|string $boardId,
    ) {}

    /**
     * Items whose column matches. With two arguments it means "is one of":
     * where('Stage', 'Done') or where('Stage', ['Done', 'Stuck']). With three,
     * the operator is =, !=, >, >=, <, <=, or one of monday.com's, such as
     * contains_text, starts_with or between.
     */
    public function where(string $column, mixed $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            [$operator, $value] = [$operator === null ? 'is_empty' : 'any_of', $operator];
        }

        if (! is_string($operator)) {
            throw new InvalidArgumentException('The operator must be a string, such as \'>\' or \'contains_text\'.');
        }

        $this->wheres[] = ['column' => $column, 'operator' => $this->operator($operator), 'value' => $value];

        return $this;
    }

    /**
     * @param  array<mixed>  $values
     */
    public function whereIn(string $column, array $values): self
    {
        return $this->where($column, 'any_of', $values);
    }

    /**
     * @param  array<mixed>  $values
     */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->where($column, 'not_any_of', $values);
    }

    public function whereEmpty(string $column): self
    {
        return $this->where($column, 'is_empty', []);
    }

    public function whereNotEmpty(string $column): self
    {
        return $this->where($column, 'is_not_empty', []);
    }

    /**
     * Match items that meet any of the conditions, instead of all of them.
     */
    public function matchAny(): self
    {
        $this->matchAny = true;

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $direction = strtolower($direction);

        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("Order by asc or desc, not {$direction}.");
        }

        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    /**
     * The matching items. Pages are only fetched as you loop through them.
     *
     * @param  int  $perPage  1 to 500 items per request.
     * @return LazyCollection<int, Item>
     */
    public function get(int $perPage = 100): LazyCollection
    {
        return $this->items->forBoard($this->boardId, $perPage, $this->queryParams());
    }

    public function first(): ?Item
    {
        return $this->get(perPage: 1)->first();
    }

    /**
     * The query_params this search sends to monday.com. Looks up the board's
     * columns to turn titles, labels, dates and people into what monday.com
     * expects.
     *
     * @return array<string, mixed>
     */
    public function queryParams(): array
    {
        if ($this->wheres === [] && $this->orders === []) {
            return [];
        }

        $board = $this->boards->find($this->boardId)
            ?? throw new MondayException("Board {$this->boardId} doesn't exist, or your token can't see it.");

        $rules = [];

        foreach ($this->wheres as $where) {
            array_push($rules, ...$this->rules($this->column($board, $where['column']), $where['operator'], $where['value']));
        }

        $orders = array_map(fn (array $order) => [
            'column_id' => $this->column($board, $order['column'])->id,
            'direction' => $order['direction'],
        ], $this->orders);

        return array_filter([
            'rules' => $rules,
            'operator' => $this->matchAny ? 'or' : null,
            'order_by' => $orders,
        ], fn ($value) => $value !== null && $value !== []);
    }

    private function operator(string $operator): string
    {
        $operator = self::SYMBOLS[$operator] ?? $operator;

        if (! in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Unknown operator {$operator}. Use =, !=, >, >=, <, <= or one of monday.com's: ".implode(', ', self::OPERATORS).'.');
        }

        return $operator;
    }

    private function column(Board $board, string $idOrTitle): Column
    {
        return $board->column($idOrTitle)
            ?? throw new InvalidArgumentException("The board {$board->name} has no column {$idOrTitle}. Its columns are: ".$board->columns->map(fn (Column $column) => "{$column->title} ({$column->id})")->join(', ').'.');
    }

    /**
     * The monday.com rules for one condition. Most become one rule.
     *
     * @return list<array<string, mixed>>
     */
    private function rules(Column $column, string $operator, mixed $value): array
    {
        $rule = fn (string $operator, array $values) => ['column_id' => $column->id, 'compare_value' => $values, 'operator' => $operator];

        if ($operator === 'is_empty' || $operator === 'is_not_empty') {
            return [$rule($operator, [])];
        }

        $values = array_values(array_map(
            fn ($value) => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value,
            is_array($value) ? $value : [$value],
        ));

        if ($operator === 'between' && count($values) !== 2) {
            throw new InvalidArgumentException('between needs two values: [from, to].');
        }

        switch ($column->type) {
            case 'status':
            case 'dropdown':
                // monday.com compares label IDs; label names match nothing.
                $values = array_map(fn ($value) => $this->labelId($column, $value), $values);
                break;

            case 'people':
                $values = array_map(fn ($value) => is_string($value) && preg_match('/^(person|team)-/', $value) ? $value : "person-{$value}", $values);
                break;

            case 'date':
                // A single day needs "EXACT" in front; between and words such as TODAY don't.
                if ($operator !== 'between' && count($values) === 1 && is_string($values[0]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $values[0])) {
                    $values = ['EXACT', $values[0]];
                }
                break;

            case 'numbers':
                // monday.com fails on between for numbers, so it becomes two rules.
                if ($operator === 'between') {
                    return [$rule('greater_than_or_equals', [$values[0]]), $rule('lower_than_or_equal', [$values[1]])];
                }
                break;
        }

        return [$rule($operator, $values)];
    }

    private function labelId(Column $column, mixed $value): int
    {
        $labels = $column->labels();

        if (is_string($value) && ($id = array_search($value, $labels, true)) !== false) {
            return $id;
        }

        if (is_int($value)) {
            return $value;
        }

        $label = is_scalar($value) ? (string) $value : get_debug_type($value);

        throw new InvalidArgumentException("{$column->title} has no label \"{$label}\". Its labels are: ".implode(', ', $labels).'.');
    }
}
