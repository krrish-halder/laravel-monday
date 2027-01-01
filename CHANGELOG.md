# Changelog

All notable changes to this package are listed here. It follows [Semantic Versioning](https://semver.org).

## Unreleased

## 0.3.0 - 2027-01-01

### Added

- `Monday::items()->search($boardId)` finds items by their column values, with `where()`, `whereIn()`, `whereNotIn()`, `whereEmpty()`, `whereNotEmpty()`, `orderBy()`, `matchAny()`, `get()` and `first()`. It converts label names, dates, people and number ranges into the format monday.com expects, and throws for labels and columns that don't exist.
- `Monday::items()->forBoard()` takes monday.com's `query_params`.
- `Monday::items()->createSubitem()` and `subitems()`, and `Item::$parentItemId`.
- `Monday::users()`: `me()`, `list()`, `find()` and `findByEmail()`. `Monday::teams()`: `list()` and `find()`.
- `Monday::groups()`: `create()`, `rename()`, `duplicate()`, `archive()` and `delete()`.
- `Monday::columns()`: `create()`, `rename()`, `changeDescription()` and `delete()`, with a `ColumnType` enum.

### Changed

- `MondayClient::fromConfig()` returns a `MondayClient`. It used `new static`, which failed for subclasses with another constructor, such as the fake.
- Lists from monday.com skip entries that aren't objects, instead of failing.

## 0.2.0 - 2027-01-01

### Added

- `php artisan monday:boards` lists the boards your token can see, with their IDs.
- `php artisan monday:board {id}` shows a board's groups and columns, and the labels of its status and dropdown columns, with their IDs.
- `Column::labels()` returns a status or dropdown column's labels, keyed by label ID, without deactivated labels.
- `Board::$type`: `board`, `sub_items_board`, `document` or `custom_object`.
- `Monday::updates()` posts, replies to, edits, deletes and reads updates (an item's comments), and can mention people and teams.
- `Monday::files()` uploads files to file columns, updates and replies from a path, an uploaded file or a stream, and reads an item's files. Updates include their `files`. Uploads have their own timeout, `MONDAY_UPLOAD_TIMEOUT` (120 seconds).
- `Monday::webhooks()` creates, lists and deletes board webhooks, with a `WebhookEvent` enum of the events.
- `Route::mondayWebhooks()` receives webhooks: it answers monday.com's URL check, rejects unsigned requests when `MONDAY_SIGNING_SECRET` is set, and dispatches a `WebhookReceived` event for each webhook.

## 0.1.0 - 2027-01-01

The first release.

### Added

- `Monday::query()` sends GraphQL queries and mutations to monday.com with the token and a pinned `API-Version`, and returns their data.
- `MondayException`, thrown for monday.com errors and failed requests, with the error code, every error, and any partial data.
- Retries for rate-limited requests, after the wait in `Retry-After`.
- `withToken()` and `withApiVersion()` for a single call.
- `Monday::fake()` and its assertions for testing apps.
- `Monday::boards()->list()` and `find()`, returning `Board` objects with their groups and columns.
- `Monday::items()->find()`, and `forBoard()`, which reads every item on a board one page at a time.
- `Item`, `Group`, `Column` and `ColumnValue` objects, with `$item->text()` and `$item->value()` for column values.
- `Monday::items()->create()`, `update()`, `rename()`, `move()`, `archive()` and `delete()`.
- `Columns` helpers that build the value format for status, dropdown, date, date and time, timeline, people, link, email, phone, long text, checkbox, numbers, rating, country and connect boards columns, and `Columns::clear()`.
