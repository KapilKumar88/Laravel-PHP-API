## Laravel 13 + Sanctum ![Status: completed](https://img.shields.io/badge/status-completed-brightgreen)

It is demo project for demonstrating the RESTfull api with laravel and sanctum and uses scribe package to create the api documentaion.

The Laravel 8 version of this project is on the [`8.x` branch](https://github.com/KapilKumar88/Laravel-PHP-API/tree/8.x).

## How to use

Clone the repository, then pick one of the options below.

    git clone https://github.com/KapilKumar88/Laravel-PHP-API.git
    cd Laravel-PHP-API

| Option | You need |
|---|---|
| 1. Everything in Docker | Docker |
| 2. Dev container | Docker, VS Code, Dev Containers extension |
| 3. Database and Mailpit in Docker | Docker, PHP 8.3+, Composer |
| 4. Without Docker | PHP 8.3+, Composer, MySQL |

Options 1 to 3 use the same ports and database volume, so run one at a time. The Docker setup is for local development only.

Once running:

- App: http://localhost:8000
- API documentation and Postman collection: http://localhost:8000/docs
- Outgoing mail (options 1 to 3): http://localhost:8025

### 1. Everything in Docker

    docker compose up --build

The first start installs dependencies, migrates and seeds the database. It is ready when the log shows that the development server has started.

Run commands inside the container, for example `docker compose exec app php artisan route:list`. Stop with `docker compose down`; add `-v` to also delete the database.

**Autocomplete in your editor:** `vendor` is kept in a Docker volume. To copy it into the project folder, run this once the app has started, and again after changing dependencies:

    docker compose cp app:/var/www/html/vendor .

### 2. Dev container

Open the project in VS Code and run **Dev Containers: Reopen in Container** from the command palette. The editor's terminal and PHP extensions then run inside the container, so autocomplete works and commands need no prefix:

    php artisan route:list

On the first start, wait for the dependencies to finish installing.

### 3. Database and Mailpit in Docker, PHP on your machine

    docker compose up -d db mailpit
    cp .env.example .env

Set these in `.env`:

    DB_PORT=3307
    DB_USERNAME=laravel
    DB_PASSWORD=secret
    MAIL_HOST=127.0.0.1
    MAIL_FROM_ADDRESS=noreply@example.com

Then:

    composer install
    php artisan key:generate
    php artisan migrate --seed
    php artisan serve

To run the tests with option 3 or 4, first create an empty MySQL database named `laravel_testing`. With option 3 it already exists.

### 4. Without Docker

1. Copy `.env.example` to `.env` and edit the database credentials.
2. Run `composer install`, `php artisan key:generate`, `php artisan migrate --seed` and `php artisan serve`.
