# Laradar

A self-hostable monitoring backend and dashboard for Laravel applications: see what your Laravel
apps are doing, on your own server, without losing an event because something was down.

Laradar is under development and not ready for use.

[GUIDE.md](GUIDE.md) explains how to install it on a server with Docker Compose, and how to run it.

## Run it locally

You need PHP 8.4, Composer, Node, PostgreSQL and ClickHouse, each database server with an empty database named
`laradar`. Laradar is tested on ClickHouse 26.12 and PostgreSQL 18.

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

Run `php artisan laradar:user` once: it creates a user and a team they own.

[The guide](GUIDE.md) covers what is the same everywhere: [users](GUIDE.md#users), [mail](GUIDE.md#mail),
[watching the pipeline](GUIDE.md#watching-it), [quarantine](GUIDE.md#replaying-quarantine), [retention](GUIDE.md#retention) and
[upgrading](GUIDE.md#upgrading). Leave out `docker compose exec …` before its commands, and restart both processes after changing `.env`.

### Accepting batches

- PHP needs `enable_post_data_reading = Off` and a `post_max_size` of at least `9M`. Set both in `php.ini`, or for
  PHP-FPM in the pool:

  ```ini
  php_admin_flag[enable_post_data_reading] = off
  php_admin_value[post_max_size] = 9M
  ```

  A `.user.ini` file is not enough, because PHP reads it only after it has handled the request body.
- A proxy in front of Laradar must allow request bodies of 9 MB.
- Laradar accepts no batches while the disk of its spool has less than 5 GB free. The watchers keep them until
  there is room. `LARADAR_SPOOL_MIN_FREE_BYTES` changes that floor.

## Licence

[AGPL-3.0](LICENSE)
