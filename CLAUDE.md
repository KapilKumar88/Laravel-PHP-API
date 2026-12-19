# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

A demo REST API (task CRUD with file uploads) on Laravel 13, Sanctum 4 token auth, and Scribe 5 for API docs. PHP `^8.3` (Docker uses 8.4). The Laravel 8 version lives on the `8.x` branch.

## Commands

With Docker (no local PHP needed): `docker compose up --build`, then prefix commands with `docker compose exec app`. `docker/entrypoint.sh` does the setup on each start.

Without Docker:

```bash
composer install
cp .env.example .env            # then set MySQL credentials (default DB: laravel_rest_api)
php artisan key:generate
php artisan migrate --seed      # 20 users (password: "password"), 100 tasks
php artisan storage:link        # required for uploaded-file URLs to resolve
php artisan serve               # API docs and Postman collection at /docs

php artisan test                                        # all tests
vendor/bin/phpunit tests/Feature/TaskTest.php           # one file
vendor/bin/phpunit --filter test_update                 # one test

php artisan scribe:generate     # regenerate API docs

```

`vendor/bin/pint` formats code (`--test` only reports). The existing files have not been reformatted.

Feature tests use the MySQL database `laravel_testing` (created by `docker/mysql-init.sql` on a fresh volume). Keep MySQL: see the status gotcha below. Tests of the email rules do a real DNS lookup.

## Architecture

API routes live in `routes/api.php` under `/api/v1`, with controllers in `App\Http\Controllers\Api\V1`. `routes/web.php` and `App\Http\Controllers\Auth` exist only to serve the password-reset form that the emailed link opens.

**Request flow:** FormRequest (`app/Http/Requests/{Api/V1,Web}`) → controller → repository → Eloquent model.

**Repositories:** controllers type-hint an interface (`TaskRepositoryInterface`, `UserRepositoryInterface`), bound in `App\Providers\RepositoryServiceProvider`. Shared CRUD is in `BaseRepository`; its `get`/`first`/`exists` take `['column' => value]` equality conditions. A new repository needs an interface, an implementation, and a binding there. `LoginController` is the exception and queries `User` directly.

**Ownership** is enforced by adding `'user_id' => Auth::id()` to repository conditions before acting; there are no policies. `repository->update()` and `delete($id)` look up by ID alone, so the ownership check must come first.

**Responses:** every controller returns through the helpers in the base `Controller`:

- `sendResponse($message, $data, $code)` → `{success: true, message, data?}`
- `sendError($message, $code, $data)` → `{success: false, message, data?}`; `$code` defaults to **404**
- `sendInternalError(['class', 'function', 'message'])` → writes an `error_logs` row and returns only its `error_id` to the client. If that write fails, it logs to `storage/logs/error_log.log`.

Controller actions wrap their body in `try/catch` and call `sendInternalError` in the catch.

**Framework setup:** routing, middleware and exception rendering are in `bootstrap/app.php`, providers in `bootstrap/providers.php`, rate limits in `AppServiceProvider`. `config/cache.php`, `session.php` and `queue.php` default to file/sync because there are no database tables for them, and `config/auth.php` keeps the `password_resets` table name.

**Globals:** `app/Constants/constants.php` (autoloaded through composer) defines the `HTTP_*` status constants and `UPLOAD_DISK`. `app/Helpers/helpers.php` is also autoloaded.

**File uploads:** `Media` is a polymorphic (`model`) attachment. `TaskController::uploadTaskFiles` stores files under `task-{id}/` on `UPLOAD_DISK`. `Task` appends a `file_url` array and hides the `media` relation, so serializing a list of tasks queries media once per task. Deleting a task removes its `Media` rows through a model event, but the files stay on disk.

## Gotchas

- Task `status`: requests validate lowercase (`open`, `in_progress`, `close`) while the MySQL enum and the create default are uppercase. This depends on MySQL's case-insensitive enums; SQLite would reject the lowercase values.
- `TaskApiRequest` switches rules by HTTP method. `status` is **required** on PUT/PATCH and optional on POST.
- `title` uses `alpha_dash`, so spaces are rejected; `name` on register does too.
- Register and forgot-password validate `email:rfc,dns`, which needs working DNS.
- Register and login require `alpha_num` passwords, but the web reset form accepts any characters. A password reset to one containing symbols cannot log in through the API.
- Passing `$conditions` to `BaseRepository::delete()` fails, because it calls `destroy()` on a query builder.

## API docs

Scribe (v5) builds the docs from controller docblocks (`@group`, `@bodyParam`, `@responseFile`, `@unauthenticated`). `@responseFile` paths are relative to `storage/`, with sample payloads in `storage/responses/`. Update the docblock and samples when an endpoint changes, then regenerate. Output (`resources/views/scribe/`, `public/vendor/scribe/`, `storage/app/private/scribe/`) is committed; `.scribe/` is not.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
