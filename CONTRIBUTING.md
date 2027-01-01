# Contributing

Thanks for helping! Bug reports, ideas and pull requests are all welcome.

## Reporting a bug or suggesting an idea

- For a bug, open an issue with your Laravel and PHP versions, the query you sent, what happened and what you expected. Leave out your API token and any private board data.
- For a new feature or a bigger change, open an issue first, so we can agree on the approach before you write the code.

## Setting up

You need PHP 8.2 or newer and Composer. Fork the repository, then:

```sh
git clone https://github.com/<your-username>/laravel-monday.git
cd laravel-monday
composer install
composer test
```

The tests fake monday.com, so you don't need an account to run them.

### Testing with a specific Laravel version

GitHub Actions runs the tests on PHP 8.2 to 8.4 with Laravel 12 and 13 (Laravel 13 needs PHP 8.3 or newer). To run them locally with one version:

| Laravel | Testbench |
|---|---|
| 12 | 10 |
| 13 | 11 |

```sh
composer require "illuminate/console:12.*" "illuminate/http:12.*" "illuminate/routing:12.*" "illuminate/support:12.*" --no-update
composer require --dev "orchestra/testbench:10.*" --no-update
composer update
composer test
```

Don't commit these changes to `composer.json`.

### Trying your changes against monday.com

A free [developer account](https://developer.monday.com/api-reference/docs/developer-sandbox) gives you a sandbox and an API token.

The tests in `tests/Live` run against monday.com when `MONDAY_LIVE_API_TOKEN` is set, and are skipped otherwise. They create a private board and move it to the trash afterwards, so only use a developer account:

```sh
MONDAY_LIVE_API_TOKEN=your-token vendor/bin/phpunit --group live
```

You can also add your clone to a Laravel app as a path repository:

```sh
composer config repositories.laravel-monday '{"type": "path", "url": "../laravel-monday"}'
composer require krrish-halder/laravel-monday:@dev
```

Keep your token in the app's `.env`, never in the package.

## Sending a pull request

- Branch from `main`, and keep each pull request to one change.
- Add tests for what you change. Fake the HTTP calls with `Http::fake()`, so the tests never call monday.com.
- Make sure `composer test` passes. The tests run on every pull request.
- Run `composer format` to format the code with [Pint](https://laravel.com/docs/pint), and `composer analyse` to check it with [Larastan](https://github.com/larastan/larastan). GitHub Actions runs both, and fails if Pint would change a file or Larastan finds an error.
- Update the README and the "Unreleased" section of `CHANGELOG.md` when you change what the package does.
- Describe what you changed and why, and link the issue if there is one (for example `Closes #12`).
