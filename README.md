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

### Upgrading

1. Upgrade the server before the beacon in your applications. Records of a kind that the server does not know yet are
   kept in quarantine.
2. Let `php artisan migrate` finish before the new drainer starts.
3. Run `php artisan laradar:drain --retry-quarantined` to store what was set aside as unknown.

### Looking after the pipeline

- `php artisan laradar:status` shows how many accepted batches wait for ClickHouse and for how long, how many are in
  quarantine, and whether both databases answer. It exits with 1 if one does not. Every page shows a warning when
  the oldest batch has waited for more than five minutes, or when anything is in quarantine.
- Records that Laradar cannot read, and batches that ClickHouse refuses, are kept in quarantine. After an upgrade or
  a repair, `php artisan laradar:drain --retry-quarantined` asks the running drainer to store them again.
- `LARADAR_RETENTION_DAYS` sets how many days events are kept, from 1 to 90. The default is 30. Restart both processes
  after changing it. **Lowering it deletes the older events for good.**

### Users

- `php artisan laradar:user` creates a user and a team they own. It asks for what it needs.
- `php artisan laradar:user --reset-password` gives a user a new password and logs them out everywhere.
- `php artisan laradar:user --disable-two-factor` turns two-factor login off for a user who lost their phone and their
  recovery codes. Both options can be used together, and `--email` says which user is meant.

### Mail

Laradar mails invitations and links to reset a password. Mail is off until you set these in `.env`:

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=laradar@example.com
```

- `APP_URL` must be the address under which people reach Laradar, because every link in a mail begins with it.
- While mail is off, owners copy the link of an invitation and send it themselves, and `laradar:user --reset-password`
  replaces the reset link.
- The mailers `log` and `array`, and any `failover` or `roundrobin` that includes one of them, count as off, so that no
  link ever reaches a log file.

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
