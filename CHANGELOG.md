# Changelog

All notable changes to this package are listed here. It follows [Semantic Versioning](https://semver.org).

## Unreleased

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
