# Laravel monday.com

[![Latest version](https://img.shields.io/packagist/v/krrish-halder/laravel-monday.svg)](https://packagist.org/packages/krrish-halder/laravel-monday)
[![Tests](https://github.com/krrish-halder/laravel-monday/actions/workflows/tests.yml/badge.svg)](https://github.com/krrish-halder/laravel-monday/actions/workflows/tests.yml)
[![Code quality](https://github.com/krrish-halder/laravel-monday/actions/workflows/code-quality.yml/badge.svg)](https://github.com/krrish-halder/laravel-monday/actions/workflows/code-quality.yml)
[![Total downloads](https://img.shields.io/packagist/dt/krrish-halder/laravel-monday.svg)](https://packagist.org/packages/krrish-halder/laravel-monday)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A Laravel package for the [monday.com API](https://developer.monday.com/api-reference/docs). Read and change boards, groups, columns, items and subitems, search items by their column values, post updates, upload files, look up users and teams, and receive webhooks. It sends your GraphQL queries with the right headers, turns monday.com's errors into exceptions, retries rate-limited requests, and gives you a fake for your tests.

> This package isn't made or endorsed by monday.com.

## Requirements

- PHP 8.2 or newer
- Laravel 12 or 13

## Installation

```sh
composer require krrish-halder/laravel-monday
```

Add your API token to `.env`. You'll find it in monday.com under your profile picture > **Developers** > **API token**:

```dotenv
MONDAY_API_TOKEN=your-token
```

To change the other settings, publish the config file:

```sh
php artisan vendor:publish --tag=monday-config
```

## Usage

### Finding IDs

Most calls need the IDs of boards, groups, columns or labels. To list your boards:

```sh
php artisan monday:boards
```

The list shows 50 boards at a time, newest first. Add `--page=2` to see the next 50. It includes subitem boards and docs, because monday.com treats them as boards too.

To see a board's groups and columns, and the labels of its status and dropdown columns:

```sh
php artisan monday:board 1234567890
```

```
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
+--------+-------+--------+
| ID     | Title | Type   |
+--------+-------+--------+
| name   | Name  | name   |
| status | Stage | status |
| date4  | Date  | date   |
+--------+-------+--------+

Labels of Stage (status)
+----+---------------+
| ID | Label         |
+----+---------------+
| 0  | Working on it |
| 1  | Qualified     |
| 2  | Won           |
+----+---------------+
```

Deactivated labels aren't listed, because monday.com rejects them.

### Boards

```php
use KrrishHalder\LaravelMonday\Facades\Monday;

// One page of boards (25 by default), without their groups and columns.
$boards = Monday::boards()->list();
$boards = Monday::boards()->list(limit: 50, page: 2, state: 'all', workspaceIds: [123]);

// One board, with its groups and columns. Null if it doesn't exist.
$board = Monday::boards()->find(1234567890);

$board->name;                  // "Leads"
$board->type;                  // "board", "sub_items_board", "document" or "custom_object"
$board->groups;                // Collection of Group (id, title, color, position, archived)
$board->columns;               // Collection of Column (id, title, type, description, settings, archived)
$board->column('Stage')->id;   // find a column by ID or title
$board->group('New leads')->id;

// A status or dropdown column's labels, keyed by label ID.
$board->column('Stage')->labels(); // [0 => 'Working on it', 1 => 'Qualified', 2 => 'Won']
```

### Groups and columns

```php
use KrrishHalder\LaravelMonday\Enums\ColumnType;

// New groups go at the top of the board.
$group = Monday::groups()->create($boardId, 'Negotiation', color: '#fdab3d');
Monday::groups()->rename($boardId, $group->id, 'Negotiating');
Monday::groups()->duplicate($boardId, $group->id, 'Negotiating copy');
Monday::groups()->archive($boardId, $group->id); // with its items
Monday::groups()->delete($boardId, $group->id);  // with its items

$column = Monday::columns()->create($boardId, 'Priority', ColumnType::Status,
    description: 'How urgent the deal is',
    defaults: ['labels' => [1 => 'High', 2 => 'Low']],
    id: 'priority',    // your own ID, instead of one monday.com makes up
    after: 'status',   // the column to put it after
);
Monday::columns()->rename($boardId, 'priority', 'Urgency');
Monday::columns()->changeDescription($boardId, 'priority', 'How soon we need to act');
Monday::columns()->delete($boardId, 'priority');
```

A group color must be one of monday.com's group colors, such as `#00c875`, or monday.com uses its default color.

### Items

```php
// One item. Null if it doesn't exist.
$item = Monday::items()->find(9876543210);

$item->name;              // "Acme Inc."
$item->group->title;      // "New leads"
$item->text('status');    // "Working on it", as monday.com shows it
$item->value('status');   // ColumnValue with id, type, text and the decoded raw value
$item->createdAt;         // CarbonImmutable

// Every item on a board.
foreach (Monday::items()->forBoard(1234567890) as $item) {
    // ...
}
```

`forBoard()` returns a lazy collection: it fetches 100 items at a time (up to 500 with `perPage:`), and only fetches the next page when your loop gets there. Like Laravel's `cursor()`, each loop over it fetches the items again, so call `->all()` if you need them more than once.

### Searching items

Find a board's items by their column values. Name columns by ID or title, and write values the way monday.com shows them:

```php
$items = Monday::items()->search($boardId)
    ->where('Stage', 'Done')                        // a status or dropdown label
    ->where('Amount', '>', 1000)                    // =, !=, >, >=, <, <=
    ->where('Due', 'between', ['2027-01-01', now()])
    ->where('Owner', $userId)                       // a person's user ID
    ->where('Company', 'contains_text', 'acme')     // or any monday.com operator
    ->whereIn('Tags', ['Hot', 'Enterprise'])
    ->whereNotEmpty('Email')
    ->orderBy('Amount', 'desc')
    ->get();                                        // a lazy collection, like forBoard()

$lead = Monday::items()->search($boardId)->where('Email', 'ceo@acme.test')->first(); // or null
```

Items must match every condition, or any of them after `->matchAny()`. The other operators are `not_any_of`, `contains_terms`, `not_contains_text`, `starts_with`, `ends_with`, `within_the_last` and `within_the_next`, plus `whereEmpty()` and `whereNotIn()`.

monday.com needs some values in a special format, and quietly finds nothing when they're wrong. The search looks up the board's columns first and converts them for you: label names become label IDs, dates get the `EXACT` prefix, user IDs become `person-123`, and a number `between` becomes two conditions, because monday.com fails on it. A label or column that doesn't exist throws an `InvalidArgumentException` that lists the real ones.

With `Monday::fake()`, answer both queries a search sends: the column lookup (it contains `columns {`) and the items (`items_page`).

### Creating and updating items

Pass column values keyed by column ID. The `Columns` helpers build the JSON format each column type expects:

```php
use KrrishHalder\LaravelMonday\Columns;

$item = Monday::items()->create($boardId, 'Acme Inc.', [
    'status' => Columns::status('Qualified'),
    'date4' => Columns::date(now()),
    'person' => Columns::people([$userId]),
    'email' => Columns::email('ceo@acme.test'),
    'text' => 'Plain text goes in as it is',
    'numbers' => 42,
], groupId: 'new_leads');

Monday::items()->update($boardId, $item->id, [
    'status' => Columns::status('Won'),
    'text' => Columns::clear(),
]);

Monday::items()->rename($boardId, $item->id, 'Acme Corporation');
Monday::items()->move($item->id, 'won_deals');
Monday::items()->archive($item->id);
Monday::items()->delete($item->id);

// Subitems have their own board, with its own columns.
$subitem = Monday::items()->createSubitem($item->id, 'Call the CEO', ['status' => Columns::status('Working on it')]);
$subitem->parentItemId; // the item's ID
$subitem->boardId;      // the subitems board

Monday::items()->subitems($item->id); // Collection of Item
```

`create()`, `update()`, `rename()` and `move()` return the updated `Item`. `update()` only changes the columns you pass. Pass `createLabelsIfMissing: true` to `create()` or `update()` to add status and dropdown labels that don't exist yet.

Archived and deleted items go to monday.com's trash, so `find()` still returns them, with `state` set to `archived` or `deleted`.

| Column type | Helper | Example |
|---|---|---|
| Status | `Columns::status($label)` | `Columns::status('Done')`, or a label ID: `Columns::status(1)` |
| Dropdown | `Columns::dropdown($labels)` | `Columns::dropdown(['Hot', 'Enterprise'])` |
| Date | `Columns::date($date)` | `Columns::date('2027-01-15')` keeps the day as given |
| Date with time | `Columns::dateTime($dateTime)` | `Columns::dateTime(now())` converts to UTC, which monday.com stores |
| Timeline | `Columns::timeline($from, $to)` | `Columns::timeline('2027-01-01', '2027-01-31')` |
| People | `Columns::people($personIds, $teamIds)` | `Columns::people([123], [456])` |
| Link | `Columns::link($url, $text)` | `Columns::link('https://laravel.com', 'Laravel')` |
| Email | `Columns::email($email, $text)` | `Columns::email('ceo@acme.test')` |
| Phone | `Columns::phone($phone, $countryCode)` | `Columns::phone('+12025550169', 'US')` |
| Long text | `Columns::longText($text)` | `Columns::longText("Line one\nLine two")` |
| Checkbox | `Columns::checkbox($checked)` | `Columns::checkbox(true)` |
| Numbers | a number, or `Columns::number()` | `42.5` |
| Text | a string | `'Plain text'` |
| Rating | `Columns::rating($rating)` | `Columns::rating(4)` |
| Country | `Columns::country($code, $name)` | `Columns::country('IN', 'India')` |
| Connect boards | `Columns::connect($itemIds)` | `Columns::connect([111, 222])` |
| Any column | `Columns::clear()` | empties it |

For other column types, pass the array from [monday.com's column types reference](https://developer.monday.com/api-reference/reference/column-types-reference).

### Updates

Updates are the comments on an item:

```php
// Post an update. People and teams you mention get a notification.
$update = Monday::updates()->create($itemId, 'The contract is signed.', mentionUserIds: [$userId]);

Monday::updates()->reply($update->id, 'Great news!');
Monday::updates()->edit($update->id, 'The contract is signed and sent.');
Monday::updates()->delete($update->id); // deletes its replies too

// Every update on an item, newest first, with their replies.
foreach (Monday::updates()->forItem($itemId) as $update) {
    $update->text;         // "The contract is signed and sent."
    $update->body;         // the same as HTML
    $update->creatorName;  // "Jane Doe"
    $update->replies;      // Collection of Update
}

// One update with its replies. Null if it doesn't exist.
$update = Monday::updates()->find($updateId);
```

The body is HTML. monday.com removes unsafe tags such as `<script>`, but other tags still render, so wrap text from your users in `e()` to show it as they typed it:

```php
Monday::updates()->create($itemId, e($request->input('comment')));
```

Like `forBoard()`, `forItem()` is lazy: it fetches 100 updates at a time (1 to 100 with `perPage:`). Replies come with their update; `find()` can't find a reply by its own ID.

### Files

```php
// Upload a file to a file column. The column keeps the files it already has.
$asset = Monday::files()->addToColumn($itemId, 'files', storage_path('app/contract.pdf'));

// A file from a request keeps the name it was uploaded with.
Monday::files()->addToColumn($itemId, 'files', $request->file('contract'));

// A stream, such as a file on S3, needs a name.
Monday::files()->addToColumn($itemId, 'files', Storage::disk('s3')->readStream('contracts/42.pdf'), name: 'contract.pdf');

// Attach a file to an update or a reply.
Monday::files()->addToUpdate($update->id, storage_path('app/photo.jpg'));

$asset->name;       // "contract.pdf"
$asset->url;        // opens the file for people signed in to monday.com
$asset->publicUrl;  // downloads the file without signing in, for one hour

// Every file on an item: in its file columns, its files gallery and its updates.
Monday::files()->forItem($itemId);
Monday::files()->forItem($itemId, ['files']); // only the files in these columns

Monday::files()->find($assetId);
$update->files; // the files on an update

// Remove every file from a column.
Monday::items()->update($boardId, $itemId, ['files' => Columns::clear()]);
```

Files are streamed, so big files aren't loaded into memory. monday.com takes files up to 500 MB. Uploads get 120 seconds by default; set `MONDAY_UPLOAD_TIMEOUT` to change it.

### Webhooks

monday.com can call your app when something happens on a board. Add the route to `routes/web.php`:

```php
Route::mondayWebhooks('monday/webhooks');
```

The route answers monday.com's URL check, skips Laravel's CSRF check (monday.com can't send a token), and dispatches a `WebhookReceived` event for each webhook. Then subscribe a board to an event:

```php
use KrrishHalder\LaravelMonday\Enums\WebhookEvent;

$webhook = Monday::webhooks()->create($boardId, route('monday.webhooks'), WebhookEvent::CreateItem);

// Some events take a config, such as the column to watch.
Monday::webhooks()->create($boardId, route('monday.webhooks'), WebhookEvent::ChangeSpecificColumnValue, ['columnId' => 'status']);

Monday::webhooks()->forBoard($boardId); // Collection of Webhook
Monday::webhooks()->delete($webhook->id);
```

The URL must be public: monday.com sends it a challenge straight away, and `create()` throws if nothing answers.

Listen for the event in your app:

```php
use KrrishHalder\LaravelMonday\Events\WebhookReceived;

Event::listen(function (WebhookReceived $event) {
    $event->type;             // "create_pulse"
    $event->boardId;          // "1234567890"
    $event->itemId;           // "9876543210"
    $event->userId;           // who made the change
    $event->triggeredAt;      // CarbonImmutable
    $event->get('columnId');  // any other field monday.com sent
    $event->get('value');
});
```

`type` is monday.com's name for what happened, and it isn't always the name of the event you subscribed to: `create_item` sends `create_pulse`, and column changes send `update_column_value`.

monday.com sends a webhook again once a minute for 30 minutes until your app answers with a 2xx status. So do slow work in a queued listener, and skip events you've already handled: every retry has the same `$event->triggerUuid`.

#### Signed webhooks

monday.com signs webhooks that were created with a monday.com app's OAuth token. Set the app's Signing Secret to reject requests that aren't signed with it:

```dotenv
MONDAY_SIGNING_SECRET=your-signing-secret
```

`$event->claims` then holds the signed token's claims, such as `accountId` and `userId`. Webhooks created with a personal API token aren't signed, so leave the secret empty for them, and put a long random string in the route's URL so it can't be guessed.

### Users and teams

```php
$me = Monday::users()->me(); // the user the token belongs to

$user = Monday::users()->findByEmail('jane@acme.test'); // or find($id)
$user->name;      // "Jane Doe"
$user->kind;      // admin, member, guest or viewer
$user->status;    // ACTIVE, INACTIVE or PENDING
$user->timezone;  // "Asia/Kolkata"
$user->teamIds;

Monday::users()->list(name: 'Jan', limit: 50, page: 1); // names that start with "Jan"

$team = Monday::teams()->find($teamId); // or list()
$team->userIds;
```

Use the IDs for people columns and mentions: `Columns::people([$user->id])` or `Monday::updates()->create($itemId, 'Please check', mentionUserIds: [$user->id])`.

### Any query

Send any query or mutation. You get back its `data`:

```php
use KrrishHalder\LaravelMonday\Facades\Monday;

$data = Monday::query('query { me { id name } }');

$data['me']['name']; // "Jane Doe"
```

Pass variables as the second argument:

```php
$data = Monday::query(
    'mutation ($board: ID!, $name: String!) { create_item (board_id: $board, item_name: $name) { id } }',
    ['board' => 1234567890, 'name' => 'New lead'],
);

$itemId = $data['create_item']['id'];
```

You can also inject the client instead of using the facade:

```php
use KrrishHalder\LaravelMonday\MondayClient;

public function __construct(private MondayClient $monday) {}
```

To send another token for one call, for example an OAuth token of another account:

```php
Monday::withToken($account->monday_token)->query('query { boards { id name } }');
```

### Errors

monday.com answers most errors with HTTP 200 and an `errors` list. Any error, and any failed request, throws a `MondayException`:

```php
use KrrishHalder\LaravelMonday\Exceptions\MondayException;

try {
    Monday::query($mutation, $variables);
} catch (MondayException $e) {
    $e->getMessage();  // "Incorrect column value formatting"
    $e->errorCode();   // "ColumnValueException"
    $e->errors;        // every error monday.com returned
    $e->data();        // any data returned next to the errors
    $e->getCode();     // the HTTP status, such as 429
}
```

### Rate limits

When monday.com rate-limits a request (HTTP 429), the client waits as long as the `Retry-After` header says and tries again, up to 3 times. Waits longer than 60 seconds and the daily call limit aren't retried, so the exception reaches you. Set `MONDAY_RETRY_TIMES` and `MONDAY_RETRY_MAX_WAIT` to change this.

Only rate-limited requests are retried. A mutation that timed out may still have run on monday.com, so retrying it could create the same item twice.

### API version

Every request is pinned to one [API version](https://developer.monday.com/api-reference/docs/api-versioning), `2026-10` by default. monday.com releases a new version every quarter, and new versions can contain breaking changes. To move to a newer one, set it in `.env`:

```dotenv
MONDAY_API_VERSION=2027-01
```

Or for one call: `Monday::withApiVersion('2027-01')->query(...)`.

## Testing your app

`Monday::fake()` stops all requests to monday.com. Give it the data to return, keyed by text the query contains:

```php
use KrrishHalder\LaravelMonday\Facades\Monday;

$fake = Monday::fake([
    'boards' => ['boards' => [['id' => '1', 'name' => 'Leads']]],
    'create_item' => ['create_item' => ['id' => '99']],
]);

// ... run the code you're testing ...

$fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'create_item')
    && $variables['name'] === 'New lead');
$fake->assertSentCount(1);
```

All the methods above work with the fake too. Return what monday.com would return for the query:

```php
Monday::fake(['boards' => ['boards' => [['id' => '1', 'name' => 'Leads']]]]);

Monday::boards()->find(1)->name; // "Leads"
```

A query that matches nothing returns `[]`. You can also pass a closure that gets the query and variables, and return a `MondayException` to test your error handling:

```php
Monday::fake(['create_item' => new MondayException('Item name too long')]);
```

The other assertions are `assertNotSent()` and `assertNothingSent()`. The fake records an upload like a query, with the file's name as the `file` variable:

```php
$fake->assertSent(fn (string $query, array $variables) => str_contains($query, 'add_file_to_column')
    && $variables['file'] === 'contract.pdf');
```

## Coming next

- Creating and duplicating boards
- Workspaces and folders
- Signing in with monday.com (OAuth) for monday.com apps

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

If you find a security problem, please report it privately through [GitHub's security advisories](https://github.com/krrish-halder/laravel-monday/security/advisories/new) instead of opening an issue.

## License

MIT. See [LICENSE](LICENSE).
