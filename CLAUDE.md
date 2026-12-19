# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

A demo REST API (task CRUD with file uploads) on Laravel 8, Sanctum token auth, and Scribe for API docs. PHP `^7.3|^8.0`.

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

vendor/bin/phpunit                                      # all tests
vendor/bin/phpunit tests/Feature/ExampleTest.php        # one file
vendor/bin/phpunit --filter testBasicTest               # one test

php artisan scribe:generate     # regenerate API docs

npm install && npm run dev      # Laravel Mix assets (npm run prod for production)
```

There is no local linter; style is enforced by StyleCI with the `laravel` preset (`.styleci.yml`).

The SQLite lines in `phpunit.xml` are commented out, so tests run against the database in `.env`. Only placeholder tests exist.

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

**Globals:** `app/Constants/constants.php` (autoloaded through composer) defines the `HTTP_*` status constants and `UPLOAD_DISK`. `app/Helpers/helpers.php` is also autoloaded.

**File uploads:** `Media` is a polymorphic (`model`) attachment. `TaskController::uploadTaskFiles` stores files under `task-{id}/` on `UPLOAD_DISK`. `Task` appends a `file_url` array and hides the `media` relation, so serializing a list of tasks queries media once per task. Deleting a task removes its `Media` rows through a model event, but the files stay on disk.

## Gotchas

- Task `status`: requests validate lowercase (`open`, `in_progress`, `close`) while the MySQL enum and the create default are uppercase. This depends on MySQL's case-insensitive enums; SQLite would reject the lowercase values.
- `TaskApiRequest` switches rules by HTTP method. `status` is **required** on PUT/PATCH and optional on POST.
- `title` uses `alpha_dash`, so spaces are rejected; `name` on register does too.
- Register and forgot-password validate `email:rfc,dns`, which needs working DNS.
- Register and login require `alpha_num` passwords, but the web reset form accepts any characters. A password reset to one containing symbols cannot log in through the API.
- Send `Accept: application/json` to the API. Without it, an unauthenticated request tries to redirect to a `login` route that does not exist.
- Passing `$conditions` to `BaseRepository::delete()` fails, because it calls `destroy()` on a query builder.

## API docs

Scribe (v2) builds the docs from controller docblocks (`@group`, `@bodyParam`, `@responseFile`, `@unauthenticated`). `@responseFile` paths are relative to `storage/`, with sample payloads in `storage/responses/`. Update the docblock and samples when an endpoint changes, then regenerate. Output (`resources/docs/`, `resources/views/scribe/`, `public/vendor/scribe/`, `storage/app/scribe/`) is committed.
