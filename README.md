# Laradar

A self-hostable monitoring backend and dashboard for Laravel applications: see what your Laravel
apps are doing, on your own server, without losing an event because something was down.

The current release is 0.4.0. The guide names its [limits](GUIDE.md#limits).

[GUIDE.md](GUIDE.md) explains how to install it on a server, and how to run it. There are two equal ways: with Docker Compose, or
[without Docker](GUIDE.md#without-docker), as an ordinary Laravel application behind nginx and PHP-FPM, with its two workers under Supervisor or systemd.

## Run it locally

You need PHP 8.4, Composer, Node, PostgreSQL and ClickHouse, each database server with an empty database named
`laradar`. Laradar is tested on ClickHouse 26.12 and PostgreSQL 18, and needs PostgreSQL 15 or later.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run dev
```

Laradar runs as three processes from the same code, on the same host:

```bash
php artisan serve           # web
php artisan laradar:drain   # moves accepted events into ClickHouse
php artisan laradar:notify  # sends alerts. Everything else works without it
```

The last two exit from time to time by design, so run them under something that restarts them.

Run `php artisan laradar:user` once: it creates a user and a team they own.

[The guide](GUIDE.md) covers what is the same everywhere: [users](GUIDE.md#users), [mail](GUIDE.md#mail), [alerts](GUIDE.md#alerts),
[watching the pipeline](GUIDE.md#watching-it), [quarantine](GUIDE.md#replaying-quarantine), [retention](GUIDE.md#retention) and
[upgrading](GUIDE.md#upgrading). Its [table of commands](GUIDE.md#commands-without-docker) shows what to type without containers. Restart all processes after changing `.env`.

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

Laradar, laradar-beacon and laradar-watcher have versions of their own, all beginning with 0.1.0. Only the image is built by itself,
once a version is tagged. In this order:

1. `composer pre-commit` with PHP 8.4.
2. `bash tests/EndToEnd/run.sh`, with exactly the commits of all three repositories that belong together. It has to end with `PASSED`.
3. Rename `tests/Releases/unreleased` and its key in `EarlierReleasesTest` to the version; without one, add a directory as before: what this version
   writes, tolerates and sets aside, and the rows it makes.
   **Never edit that of a published version:** it shows that an upgrade can still read what the older one accepted.
4. Set the version in `compose.yaml` and at the top of `GUIDE.md`, without a suffix. `ReleaseFilesTest` compares the two.
5. Tag the commit for a trial, and push the tag:

   ```bash
   git tag -a v0.1.0-rc.1 -m 'Laradar 0.1.0-rc.1'
   git push origin v0.1.0-rc.1
   ```

   `.github/workflows/release.yml` compares the tag with `compose.yaml`, builds the image on a machine of each processor, and publishes both as
   `ghcr.io/laradarapp/laradar:0.1.0-rc.1`. There is no tag `latest`. The two files that people fetch are read from the git tag itself.
6. Follow the guide on a server that has never seen Laradar, with `VERSION=0.1.0-rc.1` and with that image in the `compose.yaml` that it fetches. Upgrade an
   install of the version before as well. Then remove from the guide what it says is [not shown yet](GUIDE.md#not-shown-yet).
7. Tag `v0.1.0` in the same way, on the same commit, or on a later one that changed only words. **Never move a tag.** What turns out wrong after a trial gets
   the next `-rc`, and after a release the next version.

Only laradar-beacon needs a load test before its release. Its README has the steps, as that of laradar-watcher has for its own.

## Licence

[AGPL-3.0](LICENSE)
