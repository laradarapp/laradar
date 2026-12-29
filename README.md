# Laradar

A self-hostable monitoring backend and dashboard for Laravel applications: see what your Laravel
apps are doing, on your own server, without losing an event because something was down.

Laradar is under development and not ready for use.

## Run it locally

You need PHP 8.4, Composer, Node, PostgreSQL and ClickHouse 26.8 or later, each database server
with an empty database named `laradar`.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run dev
```

Laradar runs as two processes from the same code, on the same host:

```bash
php artisan serve           # web
php artisan laradar:drain   # moves accepted events into ClickHouse
```

The drainer exits from time to time by design, so run it under something that restarts it.

## Licence

[AGPL-3.0](LICENSE)
