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

## Releasing

Laradar, laradar-beacon and laradar-watcher have versions of their own, all beginning with 0.1.0. Nothing here is automatic. On the commit
to be released, in this order:

1. `composer pre-commit` with PHP 8.4.
2. `bash tests/EndToEnd/run.sh`, with exactly the commits of all three repositories that belong together. It has to end with `PASSED`.
3. Add a directory to `tests/Releases/` and its name to `EarlierReleasesTest`: what this version writes, tolerates and sets aside, and the rows it makes.
   **Never edit that of a published version:** it shows that an upgrade can still read what the older one accepted.
4. Set the version of the image in `compose.yaml`, and in `GUIDE.md`. `grep -rn ADDRESS-TO-FILL-IN compose.yaml GUIDE.md` finds
   the places that wait for an address.
5. Build the image from the committed files alone, never from a working directory:

   ```bash
   SOURCE=$(mktemp -d)
   git archive HEAD | tar -x -C "$SOURCE"
   docker build --tag laradar:0.1.0 "$SOURCE"
   ```

6. Follow the guide with that image, on a server that has never seen Laradar, and upgrade an install of the version before. Then
   remove from the guide what it says is [not shown yet](GUIDE.md#not-shown-yet).

Only laradar-beacon needs a load test before its release. Its README has the steps, as that of laradar-watcher has for its own. Publishing comes after all of these.

## Licence

[AGPL-3.0](LICENSE)
