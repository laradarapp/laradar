# Laradar

A self-hostable monitoring backend and dashboard for Laravel applications: see what your Laravel
apps are doing, on your own server, without losing an event because something was down.

Laradar is under development and not ready for use.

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
