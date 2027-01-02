# Installing and running Laradar

For a Laravel developer with a Linux server. You need to know neither PostgreSQL nor ClickHouse.

> The installation was run on 31 December 2026 with the published release, on a server with Debian 13, x86_64 and ext4. Backups, restoring, a stuck
> batch and quarantine were run there on 1 January 2027, with the published 0.3.1. The other commands of this guide were run on 30 December 2026 with
> images built locally, on such a server or in Docker on a Mac with an Apple processor. The install [without Docker](#without-docker) was run on 2 January 2027 on
> Ubuntu 24.04, x86_64 and ext4, with the tag `v0.3.9-rc.1`. What is still to be shown stands [at the end](#not-shown-yet).

The version that this guide installs, and the address of its `compose.yaml` and `compose.env.example`. The first commands below use both:

```bash
VERSION=0.3.9
RELEASE="https://raw.githubusercontent.com/laradarapp/laradar/v$VERSION"
```

**Install:** [Before you begin](#before-you-begin) · [First steps](#first-steps) · [Without Docker](#without-docker) · [Settings](#settings) ·
[Address, certificates and a proxy](#address-certificates-and-a-proxy) · [A name in your own network](#a-name-in-your-own-network) ·
[Mail](#mail) · [Alerts](#alerts) · [Users](#users)

**Connect an app:** [Connecting an app](#connecting-an-app) · [Shared file permissions](#shared-file-permissions) ·
[Apps in containers](#apps-in-containers) · [Measured overhead](#measured-overhead) ·
[A slow or network disk](#a-slow-or-network-disk) · [Sampled counts are not totals](#sampled-counts-are-not-totals)

**Plan:** [Sizing](#sizing) · [A disk for the spool](#a-disk-for-the-spool) · [Backups](#backups) · [Restoring](#restoring) · [Retention](#retention) ·
[When events can still be lost](#when-events-can-still-be-lost) · [Limits](#limits)

**Operate:** [Watching it](#watching-it) · [A stuck batch](#a-stuck-batch) · [Replaying quarantine](#replaying-quarantine) ·
[Purging quarantine](#purging-quarantine) · [Removing an environment](#removing-an-environment) · [Upgrading](#upgrading) ·
[Versions](#versions)

## Before you begin

- A Linux server, x86_64 or arm64, with Docker and its Compose plugin. Or without them, as an application of its own: see [Without Docker](#without-docker).
- The disk of Docker's volumes formatted with **ext4 or XFS**. Other file systems are not supported, because Laradar relies on
  a rename surviving a power cut.
- **More than 5 GB free on that disk, or no event is accepted.** Laradar keeps this much free on the disk of its spool.
- At least 4 GB of memory for ClickHouse, 8 GB recommended, and about 1 GB for the rest. See [Sizing](#sizing).
- A host name that leads to the server. A public one needs ports 80 and 443 reachable from the internet, and
  [one of your own network](#a-name-in-your-own-network) does not. Or a proxy that has a name and a certificate already.

Three pieces of software run in five containers:

| Container | What it does |
| --- | --- |
| `app` | Laradar's pages, and the address to which your apps send |
| `drain` | Laradar again: it moves accepted events from the *spool*, a directory on disk, into ClickHouse |
| `notify` | Laradar a third time: it looks for problems every minute, and sends [alerts](#alerts) to those who asked for them |
| `postgres` | Users, teams and environments |
| `clickhouse` | The events |

An event counts as accepted once it is in the spool. So none is lost while ClickHouse is away.

## First steps

1. Make a directory for the install, and fetch the two files into it. All later commands are typed in this directory.

   ```bash
   mkdir laradar && cd laradar
   curl --fail --location --remote-name "$RELEASE/compose.yaml"
   curl --fail --location --output .env "$RELEASE/compose.env.example"
   chmod 600 .env
   ```

   **A second install on the same server needs a name of its own before anything is started,** such as `COMPOSE_PROJECT_NAME=laradar-2` in its `.env`, and other
   ports. Otherwise it takes over the containers and volumes of the first.

2. Make the secrets: the first line is for `APP_KEY`, the others are for `DB_PASSWORD` and `CLICKHOUSE_PASSWORD`.

   ```bash
   echo "base64:$(openssl rand -base64 32)"
   openssl rand -hex 32
   openssl rand -hex 32
   ```

3. Fill in the five required settings at the top of `.env`: those three, `APP_URL` such as `https://laradar.example.com`, and
   `LARADAR_ADDRESS` such as `laradar.example.com`. Behind a proxy, read
   [Address, certificates and a proxy](#address-certificates-and-a-proxy) first. **Keep a copy of `APP_KEY` elsewhere.**
4. Start the databases, create the tables in both, then start everything. If one command fails, the rest is not run:

   ```bash
   docker compose up -d --wait postgres clickhouse &&
   docker compose run --rm app php artisan migrate --force &&
   docker compose up -d
   ```

5. Create yourself and a team. The command asks for what it needs:

   ```bash
   docker compose exec app php artisan laradar:user
   ```

6. Open the address and log in. Create an environment: one deployment of one app, such as the application *Shop* and the environment *Production*.
   Its settings page shows the token, and what to do in the app.
7. [Connect the app](#connecting-an-app).

**Never type `docker compose down --volumes`** (or `-v`). It deletes both databases, the spool and quarantine for good. Without that option, `down` keeps them.

## Without Docker

Laradar also runs as an ordinary Laravel application on a server of yours: a clone of its repository behind nginx and PHP-FPM, both databases from their
packages, and `drain` and `notify` kept running by Supervisor. Both ways are equal, and everything else in this guide holds for both. Choose one: an install does not move from
one to the other by itself.

You need the same as [above](#before-you-begin), without Docker: a disk with ext4 or XFS, more than 5 GB free, 4 GB of memory for ClickHouse, and a host name. And
**a PHP-FPM pool of its own**, because two settings that Laradar needs would break the forms of other apps.

These commands were run on Ubuntu 24.04. **Type them as root,** in one shell, because some use what an earlier one has set. Those that begin with
`sudo -Hu laradar` run as Laradar's own user. If a deploy tool does a part of this for you, read [With a deploy tool](#with-a-deploy-tool) first.

### The packages

1. PHP 8.4, nginx, Supervisor, and the script that adds the packages of PostgreSQL. Debian 13 has PHP 8.4 itself, so leave out the first two lines there:

   ```bash
   apt-get update && apt-get install -y software-properties-common
   add-apt-repository -y ppa:ondrej/php
   apt-get update
   apt-get install -y sudo curl git unzip gnupg nginx supervisor postgresql-common \
       php8.4-fpm php8.4-cli php8.4-curl php8.4-intl php8.4-mbstring php8.4-pgsql php8.4-xml
   ```

2. Composer, and Node, which builds the pages:

   ```bash
   curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o /usr/local/bin/composer
   chmod 755 /usr/local/bin/composer
   curl -fsSL https://deb.nodesource.com/setup_26.x | bash -
   apt-get install -y nodejs
   ```

3. PostgreSQL, in the version that Laradar is tested on. **It needs 15 or later:**

   ```bash
   /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y
   apt-get install -y postgresql-18
   ```

4. ClickHouse, **in exactly this version**. It asks for a password of its administrator, `default`. Give it one and keep it: with an empty one, every program on this server can
   read all events. The last line keeps `apt upgrade` from changing the version:

   ```bash
   CLICKHOUSE=26.12.11.7
   curl -fsSL https://packages.clickhouse.com/rpm/lts/repodata/repomd.xml.key | gpg --dearmor -o /usr/share/keyrings/clickhouse-keyring.gpg
   echo "deb [signed-by=/usr/share/keyrings/clickhouse-keyring.gpg arch=$(dpkg --print-architecture)] https://packages.clickhouse.com/deb stable main" \
       >/etc/apt/sources.list.d/clickhouse.list
   apt-get update
   apt-get install -y clickhouse-server=$CLICKHOUSE clickhouse-client=$CLICKHOUSE clickhouse-common-static=$CLICKHOUSE
   apt-mark hold clickhouse-server clickhouse-client clickhouse-common-static
   ```

### The databases

1. Limit the memory of ClickHouse to 4 GB, which is the least that Laradar needs. Otherwise it takes up to nine tenths of the server. The same file keeps its own logs to 1 GB instead of 20:

   ```bash
   cat >/etc/clickhouse-server/config.d/laradar.xml <<'XML'
   <clickhouse>
       <max_server_memory_usage>4294967296</max_server_memory_usage>
       <logger>
           <level>information</level>
           <size>100M</size>
           <count>5</count>
       </logger>
   </clickhouse>
   XML
   chown clickhouse:clickhouse /etc/clickhouse-server/config.d/laradar.xml
   systemctl restart clickhouse-server
   ```

2. Make the two passwords, and with them a database and a user in each. `clickhouse-client` asks for the password of the administrator:

   ```bash
   DB_PASSWORD=$(openssl rand -hex 32)
   CLICKHOUSE_PASSWORD=$(openssl rand -hex 32)

   sudo -u postgres psql <<SQL
   CREATE ROLE laradar LOGIN PASSWORD '$DB_PASSWORD';
   CREATE DATABASE laradar OWNER laradar;
   SQL

   clickhouse-client --password --multiquery <<SQL
   CREATE DATABASE laradar;
   CREATE USER laradar IDENTIFIED BY '$CLICKHOUSE_PASSWORD' HOST LOCAL DEFAULT DATABASE laradar;
   GRANT ALL ON laradar.* TO laradar;
   GRANT SELECT ON system.processes TO laradar;
   GRANT SELECT ON system.mutations TO laradar;
   SQL
   ```

   **Do not leave out the last two grants.** Without them events are stored, until an insert fails once. Then everything waits: see [A stuck batch](#a-stuck-batch).

Neither database can be reached from outside of the server. Both packages set that up themselves.

### The application

1. A user for Laradar, a directory for the code that only this user and nginx may enter, and one for the spool. **The spool lies outside of the code,** because a deploy that
   replaces or cleans the clone would delete accepted events with it:

   ```bash
   useradd --system --create-home --shell /bin/bash laradar
   install --directory --owner=laradar --group=www-data --mode=0750 /srv/laradar
   install --directory --owner=laradar --group=laradar --mode=0750 /var/lib/laradar /var/lib/laradar/spool
   ```

2. Clone the release whose number stands at the top of this guide, and build it. **Always take a tag, never the branch `dev`,** which holds what is not released:

   ```bash
   cd /srv/laradar
   sudo -Hu laradar git clone --branch "v$VERSION" https://github.com/laradarapp/laradar.git .
   sudo -Hu laradar composer install --no-dev
   sudo -Hu laradar npm ci
   sudo -Hu laradar npm run build
   chmod 700 storage bootstrap/cache
   ```

   The last line keeps other users away from `bootstrap/cache`, where Laravel later writes all settings, with the passwords.
3. Write `.env`. Put your own address in place of `laradar.example.com`:

   ```bash
   install --owner=laradar --group=laradar --mode=0600 /dev/null .env
   cat >.env <<ENV
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=
   APP_URL=https://laradar.example.com
   LOG_CHANNEL=daily

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=laradar
   DB_USERNAME=laradar
   DB_PASSWORD=$DB_PASSWORD

   SESSION_DRIVER=database
   CACHE_STORE=database

   CLICKHOUSE_HOST=127.0.0.1
   CLICKHOUSE_PORT=8123
   CLICKHOUSE_DATABASE=laradar
   CLICKHOUSE_USERNAME=laradar
   CLICKHOUSE_PASSWORD=$CLICKHOUSE_PASSWORD

   LARADAR_SPOOL_PATH=/var/lib/laradar/spool
   ENV
   ```

   `.env.example` in the repository is for working on Laradar itself. Do not copy it: it shows errors with their details to visitors.
4. Make the key, the tables, and the cached configuration. **Keep a copy of `APP_KEY` elsewhere:**

   ```bash
   sudo -Hu laradar php artisan key:generate --force
   sudo -Hu laradar php artisan migrate --force
   sudo -Hu laradar php artisan config:cache
   ```

### PHP-FPM and nginx

1. The pool, in `/etc/php/8.4/fpm/pool.d/laradar.conf`:

   ```ini
   [global]
   ; Lets a reload wait for what is being handled, such as a batch that arrives. It counts for every pool of this PHP.
   process_control_timeout = 30s

   [laradar]
   user = laradar
   group = laradar
   listen = /run/php/laradar.sock
   listen.owner = www-data
   listen.group = www-data
   listen.mode = 0600

   pm = dynamic
   pm.max_children = 10
   pm.start_servers = 2
   pm.min_spare_servers = 2
   pm.max_spare_servers = 4

   ; PHP would otherwise read form bodies itself, and a batch sent with such a content type would arrive empty.
   php_admin_flag[enable_post_data_reading] = off
   ; The largest batch. PHP's default of 8M refuses valid ones.
   php_admin_value[post_max_size] = 9M
   php_admin_value[memory_limit] = 256M
   ; Ends a page that hangs. PHP's own max_execution_time counts only the time in which it computes here.
   request_terminate_timeout = 120s
   ```

   - **Keep the first two settings in the pool.** In a `.user.ini` they do nothing, because PHP reads that file after the body. In `php.ini` they work, but for every app of this PHP
     version: their forms then arrive empty. `PHP_ADMIN_VALUE` in nginx does the same to every app that shares the pool, because the worker keeps the values after the request.
   - Without them, large batches are refused with `413` and those with a form's content type with `422`, again and again.

2. A certificate. With certbot, before the next point, while the page that nginx brings answers on port 80:

   ```bash
   apt-get install -y certbot python3-certbot-nginx
   certbot certonly --nginx --domain laradar.example.com --deploy-hook "systemctl reload nginx"
   ```

   One of your own works as well: put its paths into the next file. Apps trust it as described in [A name in your own network](#a-name-in-your-own-network), with `LARADAR_CA_FILE`.
3. The site, in `/etc/nginx/sites-available/laradar`:

   ```nginx
   server {
       listen 80;
       listen [::]:80;
       server_name laradar.example.com;
       access_log off;

       return 301 https://$host$request_uri;
   }

   server {
       listen 443 ssl;
       listen [::]:443 ssl;
       server_name laradar.example.com;
       root /srv/laradar/public;

       ssl_certificate /etc/letsencrypt/live/laradar.example.com/fullchain.pem;
       ssl_certificate_key /etc/letsencrypt/live/laradar.example.com/privkey.pem;

       # The addresses of invitations and password resets are secrets.
       access_log off;

       # Above the 9 MiB that Laradar accepts, so that Laradar itself refuses what is too large.
       client_max_body_size 10m;

       # Ends a client that sends nothing for so long.
       client_header_timeout 30s;
       client_body_timeout 30s;

       location / {
           try_files $uri /index.php?$query_string;
       }

       location = /index.php {
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
           fastcgi_pass unix:/run/php/laradar.sock;
       }
   }
   ```

4. Switch both on:

   ```bash
   ln -s /etc/nginx/sites-available/laradar /etc/nginx/sites-enabled/laradar
   php-fpm8.4 -t && systemctl restart php8.4-fpm
   nginx -t && systemctl reload nginx
   curl --head https://laradar.example.com/up
   ```

   The last one has to answer `200`.

- **Slow and silent clients.** nginx takes in a whole request before it hands it to PHP, so they hold none of the few PHP workers: with 90 of them connected, `/up` answered within 46 ms.
  Never set `fastcgi_request_buffering off`, which takes that away. Whoever sends nothing for 30 seconds is cut off. **But nginx has no least speed:** a client that sends one byte
  every few seconds keeps its connection, and up to 10 MB on the disk, for as long as it likes. Somebody who opens thousands can use up nginx's `worker_connections`. The
  web server of the image ends such clients, and so does Caddy below.
- **nginx writes the address of a request into its error log** when PHP does not answer, those of invitations and resets included. Let nobody else read `/var/log/nginx/error.log`.
- **Every visitor has their own address here,** so `LARADAR_TRUSTED_PROXIES` stays unset. Set it only if another proxy or a load balancer stands in front of nginx.

**Caddy in place of nginx** is simpler: it makes the certificate itself, and it ends slow clients as the image does. Write `caddy` in place of `www-data` in the pool and as the group of
`/srv/laradar`, and use this as `/etc/caddy/Caddyfile`. It was run with Caddy 2.11.9:

```caddyfile
{
	# Leaves the address of a request and its headers out of the log, because those of invitations and resets are secrets.
	log {
		format filter {
			wrap json
			fields {
				request>uri delete
				request>headers delete
			}
		}
	}
	servers {
		timeouts {
			read_body 670s
		}
	}
}

laradar.example.com {
	root * /srv/laradar/public
	request_body {
		max_size 10MiB
	}
	timeouts {
		read_timeout 30s 16384
	}
	php_fastcgi unix//run/php/laradar.sock {
		# Takes in the whole request first. Otherwise a slow client would hold a PHP worker.
		request_buffers 10MiB
	}
	file_server
}
```

### The workers

Laradar has two: `laradar:drain` moves accepted events into ClickHouse, and `laradar:notify` sends [alerts](#alerts). This guide calls them `drain` and `notify`. There is no queue worker
and nothing for cron. With Supervisor, in `/etc/supervisor/conf.d/laradar.conf`:

```ini
[program:laradar-drain]
command=php /srv/laradar/artisan laradar:drain
user=laradar
numprocs=1
autostart=true
autorestart=true
startretries=1000000
stopsignal=TERM
stopwaitsecs=120
redirect_stderr=true
stdout_logfile=/var/log/supervisor/laradar-drain.log

[program:laradar-notify]
command=php /srv/laradar/artisan laradar:notify
user=laradar
numprocs=1
autostart=true
autorestart=true
startretries=1000000
stopsignal=TERM
stopwaitsecs=30
redirect_stderr=true
stdout_logfile=/var/log/supervisor/laradar-notify.log
```

```bash
supervisorctl update
supervisorctl status
```

- **Both end every hour with status 0 and have to be started again.** `autorestart=true` does that, `unexpected` would not.
- **Exactly one process of each.** A second `drain` says `Another drainer is already running on this spool` and ends. Run `notify` only once too.
- **The same user as the pool.** `drain` and the pages both write to the spool, and `notify` reads in it how much waits.
- `TERM` lets `drain` finish the batch that it has begun, and `notify` its mail. If `drain` is killed instead, nothing is lost: the next start looks at what was stored. After a kill of
  `notify`, one mail may come twice.
- **Without `laradar-notify` everything else works,** and nobody gets an alert. `sudo -Hu laradar php artisan laradar:notify --once` looks once and ends, with status 0 if it could look at everything.
- With `startretries=3`, the default, Supervisor gives up for good when it cannot start for a few seconds.

**With systemd instead of Supervisor,** in `/etc/systemd/system/laradar-drain.service`:

```ini
[Unit]
Description=Laradar drainer
After=network.target
StartLimitIntervalSec=0

[Service]
User=laradar
ExecStart=/usr/bin/php /srv/laradar/artisan laradar:drain
Restart=always
RestartSec=5
TimeoutStopSec=120

[Install]
WantedBy=multi-user.target
```

And in `/etc/systemd/system/laradar-notify.service`. Then `systemctl daemon-reload && systemctl enable --now laradar-drain laradar-notify`:

```ini
[Unit]
Description=Laradar notifier
After=network.target
StartLimitIntervalSec=0

[Service]
User=laradar
ExecStart=/usr/bin/php /srv/laradar/artisan laradar:notify
Restart=always
RestartSec=5
TimeoutStopSec=30

[Install]
WantedBy=multi-user.target
```

Now create yourself and a team, and see whether everything answers:

```bash
sudo -Hu laradar php artisan laradar:user
sudo -Hu laradar php artisan laradar:status
```

Go on with point 6 of [First steps](#first-steps).

### With a deploy tool

A tool such as VitoDeploy, Forge or Ploi does the same from a few fields:

| Field | Value |
| --- | --- |
| Repository | `https://github.com/laradarapp/laradar.git`. Nothing in it is changed on the server |
| Branch | The tag of a release, such as `v0.3.9`. If the tool knows only branches, let its script check out the tag, as in [Upgrading](#upgrading) |
| Web directory | `public` |
| PHP | 8.4, **with a pool or user of its own for this site**, and the lines of the pool above |
| nginx | `client_max_body_size 10m;`, `access_log off;` and the two timeouts |
| Worker | `php artisan laradar:drain`, **one process**, restarted always, as the user of the site |
| A second worker, for [alerts](#alerts) | `php artisan laradar:notify`, in the same way. Both are restarted after each deploy |
| Deploy script | The commands of [Upgrading](#upgrading), without Docker |

- Make the databases, the spool and `.env` as above. If the tool brings PostgreSQL, it has to be 15 or later. **Set `LARADAR_SPOOL_PATH` to a directory outside of every release.** It is the same one after each deploy.
- **If the pool runs as another user than the one that deploys,** such as `www-data`, run both workers as the user of the pool too, and type `laradar:status` as that user.
  If that cannot be done, let both share a group, here `deploy` as the user of the code and the workers, and `www-data`. In the directory of the code:

  ```bash
  usermod --append --groups www-data deploy
  install --directory --owner=deploy --group=www-data --mode=2770 /var/lib/laradar /var/lib/laradar/spool
  chown -R deploy:www-data . && chmod 640 .env
  find storage bootstrap/cache -type d -exec chmod 2770 {} +
  ```

  The `2` in `2770` hands the group on to everything inside. Set `LOG_CHANNEL=stderr` as well, because neither could write to the other's log file. The logs of `drain` and `notify` are then those of
  Supervisor, and the log of the pages that of PHP-FPM, if the pool has `catch_workers_output = yes`. Restart PHP-FPM and Supervisor's programs afterwards: a process learns its groups when
  it starts. This needs Laradar 0.3.10 or the release that this guide belongs to.

### Commands without Docker

The rest of this guide prints the commands for Docker. Type these in their place, as root and in `/srv/laradar`. Where more differs, the section says so.

| In this guide | Without Docker |
| --- | --- |
| `docker compose exec app php artisan …`, also with `drain` or `run --rm` | `sudo -Hu laradar php artisan …` |
| `docker compose stop drain`, `start`, `restart`, and the same with `notify` | `supervisorctl stop laradar-drain`, `start`, `restart`, and `laradar-notify` |
| `docker compose logs app`, `drain` or `notify` | `tail storage/logs/laravel-*.log`. All three write to one file a day, and 14 are kept |
| `docker compose ps` | `supervisorctl status`, and `systemctl status nginx php8.4-fpm postgresql clickhouse-server` |
| `docker compose up -d` after a change in `.env` | `sudo -Hu laradar php artisan config:cache && systemctl reload php8.4-fpm && supervisorctl restart laradar-drain laradar-notify` |
| `docker compose exec app mv`, `ls` or `rm`, with `storage/spool/…` | The same program with `sudo -Hu laradar`, and `/var/lib/laradar/spool/…` |
| `docker compose exec clickhouse clickhouse-client --host=clickhouse …` | `clickhouse-client --password …` |
| `docker compose exec postgres psql --username=laradar …` | `sudo -u postgres psql …` |

## Settings

All of them are in `.env`, beside `compose.yaml`. **After a change run `docker compose up -d`.** `docker compose restart` keeps the
old values. A value that contains a `$` goes between single quotes.

| Setting | Default | Meaning, and what a mistake looks like |
| --- | --- | --- |
| `APP_KEY` | required | Encrypts tokens, two-factor secrets and sessions. Never change it: see [Backups](#backups) |
| `APP_URL` | required | The address that people and apps use. A mistake shows as links in mails that lead nowhere |
| `LARADAR_ADDRESS` | required | A host name, or `:80` behind a proxy. A mistake shows as a certificate error, or an empty page |
| `DB_PASSWORD`, `CLICKHOUSE_PASSWORD` | required | Taken by the databases at their first start only. Changed in `.env` alone afterwards, Laradar cannot log in: `laradar:status` says that the database does not answer |
| `LARADAR_TRUSTED_PROXIES` | nobody | Addresses or ranges of proxies, separated by commas. `*` is ignored, and the log says so |
| `LARADAR_HTTP_PORT`, `LARADAR_HTTPS_PORT` | `80`, `443` | Ports of the server. `127.0.0.1:8080` is reachable from the server itself only. A taken port shows as `address already in use` |
| `LARADAR_RETENTION_DAYS` | `30` | From 1 to 90. **Lowering it deletes events for good.** With a value such as `100`, every page answers `500` and `drain` restarts again and again |
| `LARADAR_SPOOL_MIN_FREE_BYTES` | `5368709120` (5 GB) | Free space below which no event is accepted. Less than 512 MB counts as 512 MB, which keeps room for `drain`. Digits only: with `5GB`, nothing is accepted and `drain` restarts again and again |
| `CLICKHOUSE_MEMORY` | `4g` | Memory limit of ClickHouse. Never less than `4g`: large batches would be refused again and again |
| `LARADAR_SPOOL_VOLUME`, `POSTGRES_VOLUME`, `CLICKHOUSE_VOLUME` | volumes of Docker | For each, the full path of a directory of the server instead. Choose before the first start: in another place Laradar begins empty |
| `MAIL_MAILER` | `array`, which is off | `smtp` turns mail on. See [Mail](#mail) |
| `MAIL_SCHEME` | empty | Empty uses TLS if the server offers it. `smtps` insists on it from the start |
| `MAIL_HOST`, `MAIL_PORT` | `127.0.0.1`, `587` | The mail server |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | empty | The account on it |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `laradar@example.com`, `Laradar` | The sender. Many mail servers refuse an address that is not of the account |
| `LARADAR_OPERATOR_EMAIL` | empty, which is nobody | One address that hears when this install itself is in trouble. See [Alerts](#alerts). A mistyped one counts as none, and `laradar:status` and the log of `notify` say so |

While a required one is empty, Compose refuses `up`, `run` and `pull`, and names it. What runs already goes on.

**Without Docker,** `.env` lies in `/srv/laradar`, and a change counts only after this:

```bash
sudo -Hu laradar php artisan config:cache
systemctl reload php8.4-fpm
supervisorctl restart laradar-drain laradar-notify
```

- `LARADAR_ADDRESS`, the two ports, the three volumes and `CLICKHOUSE_MEMORY` mean nothing there. Their places are nginx, `LARADAR_SPOOL_PATH` and `max_server_memory_usage` in
  `/etc/clickhouse-server/config.d/laradar.xml`.
- The other settings have the same names, defaults and consequences. The `DB_…` and `CLICKHOUSE_…` ones say where both databases are.

## Address, certificates and a proxy

This section is about the image. [Without Docker](#php-fpm-and-nginx), nginx or Caddy has the name and the certificate.

**Laradar has its own certificate.** Set `LARADAR_ADDRESS` to the host name. The certificate is fetched and renewed by itself. For a public name,
ports 80 and 443 must be reachable from the internet for that. For a name that only your own network knows, see
[A name in your own network](#a-name-in-your-own-network).

**A proxy in front has the certificate,** such as nginx or Caddy on the same server:

```ini
APP_URL=https://laradar.example.com
LARADAR_ADDRESS=:80
LARADAR_HTTP_PORT=127.0.0.1:8080
LARADAR_HTTPS_PORT=127.0.0.1:8443
LARADAR_TRUSTED_PROXIES=172.18.0.1
```

- **Which address to trust.** A proxy on the server itself, outside of Docker, seems to come from the address of Docker's gateway. The
  network exists only once something runs. So start the databases, look the address up, fill it in, and go on with step 4 of [First steps](#first-steps):

  ```bash
  docker compose up -d --wait postgres clickhouse
  docker network inspect laradar_default --format '{{(index .IPAM.Config 0).Gateway}}'
  ```

  Everybody else who reaches the ports may seem to come from there as well. **So trust it only while both ports begin with
  `127.0.0.1:`.** Look again after `docker compose down`: the next network may have another address. A proxy on another server has an
  address of its own; name that one, and let only it reach the ports. **`ufw` does not do this:** Docker's published ports go around it. Use the firewall of your
  hosting provider, or bind both ports to a private address, such as `LARADAR_HTTP_PORT=10.0.0.5:8080`. A proxy
  in a container of the network `laradar_default` has an address of its own there, and Laradar sees the IPv6 one.
- **What goes wrong without it.** Everybody behind the proxy shares one limit on attempts to log in or reset a password. Laradar also takes
  the visit for plain HTTP, and does not encrypt what the browser keeps.
- **Over HTTPS, browsers are told to use nothing else** for this host name for a year. Going back to plain HTTP under the same name then locks them out.
- **What the proxy has to send:** the headers `Host`, `X-Forwarded-For` and `X-Forwarded-Proto`. Caddy does this by itself.
- **It must allow bodies of 9 MiB** (9,437,184 bytes), or large batches are refused with `413` again and again. In nginx: `client_max_body_size 10m;`.
- **Its access log holds secret links:** `/reset-password/…` and `/invitations/…`. They work once and expire, but let nobody else read
  that log. Laradar itself keeps no access log.

**Plain HTTP without a proxy** is for a trial only. Passwords and tokens cross the network readable, and ingest tokens stay readable in the
browser's history even after logging out.

### A name in your own network

Laradar can run under a name that only your own network resolves, such as `laradar.internal`. Its web server then signs the certificate with an authority of
its own, and no port has to be reachable from the internet. Your apps and browsers must reach ports 80 and 443.

```ini
APP_URL=https://laradar.internal
LARADAR_ADDRESS=laradar.internal
```

**Choose a name that ends in `.internal`.** That was tried. According to the web server, Caddy, the same holds for `localhost`, names that end in `.local` or `.home.arpa`, and
IP addresses. For any other name, such as `laradar.corp`, it asks a public authority, which refuses, and there is no certificate.

Nobody knows this authority yet, so each app has to be told to trust it:

1. Once Laradar runs, copy the certificate of the authority out of it, in the directory of the install and as a user who may write to `/etc/ssl`, such as root:

   ```bash
   docker compose cp app:/data/caddy/pki/authorities/local/root.crt /etc/ssl/laradar-authority.pem
   chmod 644 /etc/ssl/laradar-authority.pem
   ```

   The second command lets the user of the app read it. Take only this file: the key beside it, `root.key`, must never leave the server.
2. Copy the file to the same place on each server of an app. If the app runs in a container, mount it there.
3. In the app's `.env`, beside the token:

   ```ini
   LARADAR_URL=https://laradar.internal
   LARADAR_CA_FILE=/etc/ssl/laradar-authority.pem
   ```

   If its configuration is cached, run `php artisan optimize` again. Then restart `laradar:watch`.

This needs laradar-beacon 0.2.2, or laradar-watcher 0.2.1 as a service of its own.

- **Before that,** `php artisan laradar:watch --check` says `the certificate of the server is not trusted` and names `LARADAR_CA_FILE`. The events wait on the server of the
  app, and nothing is lost. **Afterwards** every line begins with `ok:`.
- **Browsers show a warning** until they, or the systems they run on, trust the same certificate.
- The certificate of the authority is valid for about ten years. It lies in the volume `laradar_certificates`. If that volume is lost, Laradar makes another authority, and
  every app needs the new file.

## Mail

Laradar sends invitations, links to reset a password, and [alerts](#alerts). Mail is off until `.env` has an SMTP server:

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=laradar@example.com
MAIL_PASSWORD='the password'
MAIL_FROM_ADDRESS=laradar@example.com
```

- Every link in a mail begins with `APP_URL`.
- If a mail cannot be sent, the page of the invitation says so, and `docker compose logs app` has the kind of error. For alerts that is the log of `notify`. "Forgot password" never
  says whether a mail was sent, because that would tell who has an account.
- Use `smtp` only. The mailers `log` and `array`, and any `failover` or `roundrobin` with one of them, count as off, so that no link reaches a
  log. A `failover` between real servers logs the address of the recipient when one fails.
  With `failover` or `roundrobin`, [alerts](#alerts) are given up after about two hours without a working server, and not after six. One attempt can also hand the same mail to every server in the list.
- **Who reads the link of a reset can set the password.** With `MAIL_SCHEME` empty, mail is encrypted only if the server offers it, so somebody in between
  can prevent it. `MAIL_SCHEME=smtps` encrypts from the first byte and sends nothing otherwise, or to a server without a valid certificate. The server needs a port
  for that, usually `MAIL_PORT=465`. With port 465, an empty `MAIL_SCHEME` does the same.

## Alerts

Laradar can tell you about problems by mail. **Nobody is told anything until they ask for it,** and [mail](#mail) has to be set up.

- **About an app:** on the settings page of its environment, each person switches on *Send me alerts of this environment* for themselves.
- **About this install:** put one address into `LARADAR_OPERATOR_EMAIL`, such as that of whoever runs the server. It needs no account. Then `docker compose up -d`.

| What | When it is told | Again |
| --- | --- | --- |
| A new exception | A class and file of which nothing is stored yet occurred once | Never, unless it stayed away for as long as events are kept |
| Failed jobs | 10 in one hour, all jobs together. An attempt that is tried again does not count | After 6 hours at the earliest |
| A failed scheduled task | Once in one hour, each task for itself | After 6 hours at the earliest |
| 5xx responses | 5 percent of the requests of one hour, once there are at least 100 | After an hour that was better, and one more hour |
| No events | 24 hours of silence, after something had arrived before | After something arrived again |
| The install | For five minutes: events wait for more than five minutes, something is in quarantine, the disk of the spool is almost full or so full that events are refused, or ClickHouse lacks tables | An hour after it was over |

Everybody in a team can change the numbers of an environment, or switch one of these off, for the whole team. The page *Alerts* of an environment lists what was found in the last
`LARADAR_RETENTION_DAYS` days, also if nobody was told.

- **Hours are those of the clock, in UTC,** because that is how Laradar counts events. They are judged from the first full hour after `notify` first looked at the environment.
  What happened before is never told.
- **An environment learns for its first day.** Until 24 hours after its first event every exception would be new, so none is told.
- **Everything is looked at twice,** a minute apart, before it is told. An hour need not be over for that.
- **Several problems come in one mail,** and never more than six mails an hour for one environment. What is found beyond that waits for the next one. More than 20 new
  exceptions or failed tasks at once count as one alert that says how many there are.
- **A mail names the class of an exception and its file, and not its message,** because that can hold data of your customers. The settings page can change this for an environment.
- **If the mail server refuses,** it is tried again for six hours, at growing intervals. If it takes a mail and does not confirm it, the mail may have arrived: then it is sent twice more
  at most, so one alert can come up to three times. If `notify` is killed while it sends, one more copy can come.

**To switch alerts off,** each person does so for an environment or, on their profile page, for all at once; or the team for one kind of problem; or you, by emptying
`LARADAR_OPERATOR_EMAIL`. **While nobody has asked for alerts, nothing is sent and no page warns that nothing is checked.** That is the simple way, and `notify` can go on.

Not to run the process at all, with Docker:

```bash
docker compose up -d --scale notify=0
```

**The option has to stand in every `docker compose up -d`,** those of an upgrade included, because it holds for that one command only. After `docker compose stop notify`, too, the next
`up -d` starts it again. Without Docker, leave its program out.

**When nobody is told,** although there is a problem:

- The whole server is down, or PostgreSQL. **Let something outside of this server watch** `https://…/up`: nothing in here can report that the server is gone.
- `notify` does not run. Then every page warns, if somebody has asked for alerts, and `laradar:status` shows when it last looked at everything.
- ClickHouse is away. Nothing is judged then. Once it is back, up to 24 hours are made up for, and up to seven days of new exceptions. The address of the operator hears of it once events wait.
- Mail failed for more than six hours, or the mail server confirmed none of three attempts within about two hours. The page *Alerts* then says *Not delivered*, the log of `notify` has a line, and
  `laradar:status` names the last one that the operator did not get.
- This install was behind, or `notify` stood still for more than ten minutes, less than an hour ago. Then no silence is reported, because what is missing may still wait here.

## Users

Nobody can sign up. The first user comes from the command line, all others by invitation.

```bash
docker compose exec app php artisan laradar:user                        # a user, and a team they own
docker compose exec app php artisan laradar:user --reset-password       # a new password, and logged out everywhere
docker compose exec app php artisan laradar:user --disable-two-factor   # for a lost phone and lost recovery codes
```

- The last two can be used together. `--email` says who is meant. Passwords have at least 12 characters.
- Without mail, an owner copies the link of an invitation from the page of the team and sends it themselves.
- **Owners see the link of every invitation, and could create that account themselves,** with a password and a two-factor login of their own. So make somebody an
  owner only if you trust them with the addresses they invite. If it happened, `laradar:user --reset-password --disable-two-factor` with the `--email` of that
  account gives it back to its person.

## Connecting an app

The settings page of an environment has these steps too, with its address and token filled in. The README of
[laradar-beacon](https://github.com/laradarapp/laradar-beacon#readme) explains each.

1. In the app:

   ```bash
   composer require laradarapp/laradar-beacon
   ```
2. In the app's `.env`, with the token of the environment:

   ```ini
   LARADAR_URL=https://laradar.example.com
   LARADAR_TOKEN=the-token-of-the-environment
   ```

   If its configuration is cached, run `php artisan optimize`. Restart its queue workers.
3. As the user that the app runs as, and kept running like a queue worker, for example by Supervisor:

   ```bash
   php artisan laradar:watch
   ```

Then run `php artisan laradar:watch --check`. Every line has to begin with `ok:`. Open a page of the app: the page of the environment says when the first
events have arrived.

The package writes the events to the app's directory `storage/laradar`. The command starts the program **laradar-watcher**, called *the watcher* in this
guide, which sends them. It downloads that program the first time.

- **One watcher for each server of the app.** If several servers run the same app, each has its own, with the same token.
- **Restart `laradar:watch` after a deploy and after a changed `.env`,** and cache the configuration again before that. It reads its settings only when it starts.
- **As a service of its own:** the watcher also runs without PHP, under a user of its own. The README of
  [laradar-watcher](https://github.com/laradarapp/laradar-watcher#readme) explains it. The app then needs
  `LARADAR_ENABLED=true` instead of the address and the token, and the [shared directory](#shared-file-permissions).
- **If the certificate of Laradar comes from an authority of your own,** set `LARADAR_CA_FILE` to the full path of a PEM file with the certificate of that authority, on
  the app's server. It needs laradar-beacon 0.2.2, or laradar-watcher 0.2.1 as a service of its own. If Laradar made the authority itself, see
  [A name in your own network](#a-name-in-your-own-network).

## Shared file permissions

If the web server, the queue workers and `laradar:watch` run as the same user, there is nothing to do here.

**Otherwise this is the likeliest thing to go wrong,** and always with the watcher as a service of its own: all of them write to
`storage/laradar`. Give them one common group, on Debian and Ubuntu `www-data`. In the directory of the app, with `deploy` as the user of the queue
workers and the scheduler:

```bash
sudo usermod --append --groups www-data deploy
sudo install --directory --group=www-data --mode=2770 storage/laradar
```

- Restart PHP and the queue workers afterwards: a process learns its groups when it starts. **If you are logged in as `deploy` yourself, log out
  and in again** before the next `php artisan`. Otherwise that command cannot write to the directory.
- All of these users must also be able to enter every directory above it.
- **From laradar-watcher 0.2.2 and laradar-beacon 0.2.3, only the owner and the group can open what is in there.** Before you update an existing app, put every
  user that writes to it in the group. Then restart the watcher: it corrects the directories that its own user owns. For all others, in the directory of the app:

  ```bash
  sudo find storage/laradar -type d -exec chmod 2770 {} +
  sudo chmod 660 storage/laradar/watcher.lock
  ```
- The service of the watcher runs with the group `www-data` already. For another group, change it there.
- `php artisan laradar:watch --check`, or `laradar-watcher check` for a service of its own, names what the watcher may not do, such as
  `cannot create …: Permission denied`. What the *app* may not do stands in the app's log, in a line that begins with `Laradar could not record:`.

## Apps in containers

- The app, its queue workers and the watcher have to share **one persistent volume**, mounted at the app's `storage/laradar`.
- **Without it, everything not yet sent is lost with the container,** so at every deploy.
- Run the watcher as the user and group of the app. Once the app has answered a request, `docker compose exec app stat -c %u:%g storage/laradar/ready`,
  typed where your *app* runs, shows them. `id` does not: in many images it says `0`, although another user handles the requests.
- The README of laradar-beacon has a Compose example with `laradar:watch`, that of laradar-watcher one with its own small image.
- Platforms without a lasting local disk, such as Vapor, are not supported.

## Measured overhead

What recording costs an app. **These are measurements, not a promise.** Those in the tables were made on 30 December 2026 on an Apple M4 with macOS
that also did other work.

| In one process, median | PHP 8.3 | PHP 8.4 | Our budget |
| --- | --- | --- | --- |
| Added to a request with 100 events | **0.27 ms** | **0.31 ms** | 0.25 ms |
| Added to a request with 500 events | **1.3 ms** | **1.1 ms** | 1 ms |
| After the response, 100 events | 0.20 ms | 0.21 ms | 0.5 ms |
| After the response, 100 events, 99th percentile | 0.27 ms | 0.30 ms | 2 ms |
| Memory, 500 events | 0.12 MB | 0.12 MB | 1 MB |

| Fewer requests a second, in an app that does almost nothing else | PHP 8.3 | PHP 8.4 | Our budget |
| --- | --- | --- | --- |
| Two clients, no events | **17%** | **17%** | 15% |
| Two clients, 100 events a request | **19%** | **19%** | 15% |
| All workers busy, no events | 27% | 26% | 30% |
| All workers busy, 100 events a request | 24% | **33%** | 30% |

**The figures in bold are over the budget** that we set ourselves. The runs with PHP 8.4 in the second table were badly disturbed by other
programs. A real app spends far more time on a request, so its share is smaller.

On a server with Debian 13, x86_64 and 4 vCPUs, on 1 January 2027, laradar-beacon 0.2.0 added 0.19 to 0.24 ms to a request with 100 events. For 500 events, eight
of nine measurements gave 0.65 to 0.91 ms and **one gave 1.01 ms**, just over the budget. 16 to 17% fewer requests came through with all workers busy, within the
budget. Two clients gave no usable figure: more requests came through with the package than without. Every run is in
[tests/benchmark.md](https://github.com/laradarapp/laradar-beacon/blob/dev/tests/benchmark.md) and
[tests/load.md](https://github.com/laradarapp/laradar-beacon/blob/dev/tests/load.md) of laradar-beacon.

## A slow or network disk

The app writes a file for every recorded request, and that write has no timeout. **If the disk below `storage/laradar` hangs, it can tie up every
PHP worker and stop the whole site.**

- Keep that directory on a healthy local disk, never on NFS or another network disk.
- `LARADAR_ENABLED=false` in the app turns recording off. If its configuration is cached, run `php artisan optimize`. Then restart its queue workers.

## Sampled counts are not totals

An app can record a share of its requests, jobs, commands or tasks, with `LARADAR_SAMPLE_REQUESTS=0.1` and the like.

- **Laradar shows what was recorded, and never scales it up.** At `0.1` you see about a tenth of the requests.
- What is left out is left out with everything in it. Sampling requests therefore **also hides their exceptions**, and the jobs that they queued do not
  count as queued. A job that a worker runs is decided on by itself.

## Sizing

**These are estimates.** They rest on 100 to 150 bytes for each stored event, which was calculated, and not measured on an install in use.
An event is a request, but also each query, cache access, log line and so on: one page view can make dozens.

| Events a day | Disk for 30 days | Disk for 90 days | Memory for ClickHouse |
| --- | --- | --- | --- |
| 100,000 | under 1 GB | 1 to 2 GB | 4 GB |
| 1 million | 3 to 5 GB | 9 to 14 GB | 4 GB |
| 10 million | 30 to 45 GB | 90 to 135 GB | 8 GB |
| 100 million | 300 to 450 GB | 0.9 to 1.35 TB | 16 GB or more |

- Leave as much free again as ClickHouse uses, because it merges its files into new ones. Add the 5 GB of the spool's floor.
- `CLICKHOUSE_MEMORY` is the one setting for memory. **Never set it below `4g`.** If the log of `drain` repeats an error with code `241`, ClickHouse has
  too little: raise it and run `docker compose up -d`.
- `notify` takes about 50 MB of memory. With 50 environments, one look at all of them took under 4 seconds when it was measured on a Mac with an Apple processor, 90 days of events included.
- What the containers print is limited to 50 MB for each of the five. ClickHouse also keeps text logs of its own inside its container, in
  `/var/log/clickhouse-server`, ten files of 1,000 MB for each of two logs at most, so 20 GB. They go when the container is replaced.
- **Without Docker,** the memory is `max_server_memory_usage` in `/etc/clickhouse-server/config.d/laradar.xml`, in bytes and never below `4294967296`. Run
  `systemctl restart clickhouse-server` after a change. That file also keeps the text logs to about 1 GB.

## A disk for the spool

If ClickHouse fills the disk that the spool lies on, Laradar stops accepting events, and your apps have to hold them. A disk of its own for the
spool keeps the two apart. Do this **before the first start**:

1. Mount it, formatted with ext4 or XFS. Then make a directory on it that belongs to the user 1000, which Laradar runs as:

   ```bash
   sudo install --directory --owner=1000 --group=1000 --mode=0750 /mnt/laradar/spool
   ```

2. In `.env`: `LARADAR_SPOOL_VOLUME=/mnt/laradar/spool`, then `docker compose up -d`.

**Without Docker,** the directory belongs to `laradar` in place of `1000`, and the setting is `LARADAR_SPOOL_PATH=/mnt/laradar/spool`. The commands that make it count are below
[Settings](#settings).

- **With the wrong owner nothing is accepted.** Sending answers `500`, and `drain` restarts again and again with `Could not create` in its log.
  The same `install` command repairs it.
- The disk needs more than `LARADAR_SPOOL_MIN_FREE_BYTES` free, and beyond that room for as long as ClickHouse may be away.
- **`drain` needs 256 MB free on it,** whatever that setting says. Events that wait cannot use these up, because none are accepted with less than 512 MB free. If something else
  fills the disk that far, `drain` finishes what it has begun and then waits, and its log says once a minute `The disk of the spool is almost full`. Nothing is lost:
  accepted events wait in the spool, new ones on the servers of your apps, and both go on by themselves once there is space. Delete something else on that disk, or
  [purge quarantine](#purging-quarantine).
- **If you change the place later,** what waits in the old one, or is in quarantine there, stays there and is not stored. Stop `app`, `drain` and `notify`, copy everything with
  `sudo cp -a` into the new directory, change the setting, and run `docker compose up -d`.
- **Never delete or edit anything in it,** except as this guide says. It may be the only copy.

## Backups

Nothing is backed up by itself. In order of importance:

| What | If you lose it |
| --- | --- |
| `.env`, with `APP_KEY` | With another key, tokens can no longer be shown and two-factor login fails for everybody who uses it. Apps still deliver. Replace each token on its environment's page, and use `laradar:user --disable-two-factor` |
| PostgreSQL | All users, teams, environments and tokens. **The stored events can no longer be reached,** because new environments get new ids. Apps keep their events and are refused until they have a new token |
| ClickHouse | The history of events. New ones are recorded again after the steps in [Restoring](#restoring) |
| The spool | What was accepted but not yet stored, and everything in quarantine |

PostgreSQL is small, so copy it every day, together with `.env`, to another machine:

```bash
docker compose exec -T postgres pg_dump --username=laradar --format=custom laradar >laradar.dump
```

The dump holds hashes of tokens and passwords, and encrypted secrets. `.env` holds their key. **Whoever has both can read them, so protect that copy like the server itself.**

For ClickHouse, use its own `BACKUP` statement, which its documentation explains. It works while everything runs, and writes into the directory `backups` of
ClickHouse's volume. Copy the file from there to another machine. Each backup needs a name of its own:

```bash
docker compose exec clickhouse clickhouse-client --host=clickhouse --query="BACKUP DATABASE laradar TO File('laradar-1.zip')"
docker compose cp clickhouse:/var/lib/clickhouse/backups/laradar-1.zip .
```

The first file stays in the volume and takes up space until you delete it there. Or stop everything with `docker compose stop` and copy the directories
of all volumes together, with `sudo cp -a`. `docker volume inspect laradar_clickhouse` shows where one lies; the others are `laradar_postgres`, `laradar_spool` and
`laradar_certificates`. A copy of a running database's files is worth nothing.

**Without Docker,** in a directory outside of the clone that only root may enter:

```bash
sudo -u postgres pg_dump --format=custom laradar >laradar.dump
clickhouse-client --password --query="BACKUP DATABASE laradar TO File('laradar-1.zip')"
cp /var/lib/clickhouse/backups/laradar-1.zip .
```

Copy `/srv/laradar/.env` with them. To copy the spool, stop `laradar-drain` and `php8.4-fpm`, and use `cp -a /var/lib/laradar/spool`.

### Restoring

Laradar notes in PostgreSQL which tables it has created, **those in ClickHouse included**. So a restored PostgreSQL beside an empty ClickHouse believes that nothing is missing:
`migrate` does nothing, `drain` waits for its tables for ever, and at last no event is accepted. Step 4 is for that.

If it was left out, `laradar:status` names the missing tables and ends with status 1, and the log of `drain` names them too. Once a batch has
waited for 30 seconds, the banner says that tables are missing, without their names. Nothing repairs itself.

1. In a new directory, put the `compose.yaml` of **the version that made the backup**, the saved `.env`, and `laradar.dump`. If `.env` names directories for the
   data, those of the databases have to be empty.
2. Start only the databases. At their first start they create an empty database each:

   ```bash
   docker compose up -d --wait postgres clickhouse
   ```

3. Load the dump. It is loaded whole or not at all, and an error leaves the database empty:

   ```bash
   docker compose exec -T postgres pg_restore --username=laradar --dbname=laradar --single-transaction <laradar.dump
   ```

4. **Only if ClickHouse is empty, or if `laradar:status` names missing tables or views although others still hold data,** make Laradar forget that it has created
   tables there. It answers `DELETE` and a number:

   ```bash
   docker compose exec postgres psql --username=laradar --dbname=laradar \
       --command="DELETE FROM migrations WHERE migration ~ 'events|rollup|receipts|user_details'"
   ```

   If ClickHouse is empty, every exception would look new to the [alerts](#alerts) as well. This lets each environment learn for a day again. It answers `UPDATE` and a number. **If it says that
   the table `alert_settings` does not exist, go on:** the backup is of a version without alerts.

   ```bash
   docker compose exec postgres psql --username=laradar --dbname=laradar --command="UPDATE alert_settings SET new_since = NULL"
   ```

   If ClickHouse still has its data and nothing is missing, or you restore it from a backup of its own, leave this step out. Such a backup is loaded now. A new ClickHouse has no
   directory for it yet:

   ```bash
   DATA=$(docker volume inspect laradar_clickhouse --format '{{.Mountpoint}}')
   sudo install --directory --owner=101 --group=101 "${DATA:?}/backups"
   sudo install --owner=101 --group=101 laradar-1.zip "${DATA:?}/backups/"
   docker compose exec clickhouse clickhouse-client --host=clickhouse --query="RESTORE DATABASE laradar FROM File('laradar-1.zip')"
   ```

5. **If you have a copy of the spool,** put it back now, before `drain` starts for the first time. `SPOOL` is the directory of the copy, the one with `incoming` in it. The copy has to
   be made with `sudo cp -a` while Laradar was stopped, because that keeps the owner of the files:

   ```bash
   SPOOL=/path/of/the/copy
   docker compose run --rm --no-deps --user=0 --volume "${SPOOL:?}:/copy:ro" --entrypoint=cp app -a /copy/. storage/spool/
   ```

6. Create what is missing, and start everything:

   ```bash
   docker compose run --rm app php artisan migrate --force &&
   docker compose up -d
   ```

**If you have copies of all volumes,** made together while everything was stopped, take step 1 without the dump, and none of the others. `docker compose create` makes the
volumes without starting anything. Copy each directory into its volume with `sudo cp -a /path/of/the/copy/. …`, where `…` is the place that `docker volume inspect` shows.
Then run `docker compose up -d`.

To rehearse this on a server that already runs Laradar, add `COMPOSE_PROJECT_NAME=laradar-rehearsal` to the new `.env`, with other ports. The volumes and the network
then have names of their own that begin with it. **Put those names into every command of this guide that names a volume,** such as `laradar-rehearsal_clickhouse`: as
printed, it means the install that already runs.

**If only PostgreSQL is lost,** and ClickHouse and the spool still have their data, put `laradar.dump` into the directory of the install, and take steps 2, 3 and 6 after these
commands. `docker volume rm` **deletes for good what is left of the users, teams, environments and tokens:**

```bash
docker compose stop
docker compose rm --force postgres
docker volume rm laradar_postgres
```

**If only ClickHouse is lost,** on an install that otherwise runs, start ClickHouse empty and take steps 4 and 6. `app` can go on: what it accepts waits in the
spool until `drain` runs again. `docker volume rm` **deletes for good what is left of the events:**

```bash
docker compose stop drain
docker compose rm --stop --force clickhouse
docker volume rm laradar_clickhouse
docker compose up -d --wait clickhouse
```

**If tables are missing on an install that runs,** because `laradar:status` or the log of `drain` names them and `migrate` has nothing to do, stop `drain` and take
steps 4 and 6:

```bash
docker compose stop drain
```

The tables that are there keep their events, because Laradar can repeat all of these migrations. What was missing comes back empty: a lost table without its
events, and after a lost view the figures lack the events that were stored in the meantime. What waits in the spool is stored and counted.

- `drain` looks for its tables and views when it starts and about once a minute. **If a view is lost while it runs, it stores nothing more once it has noticed,** but the
  events that it stored in that minute are not counted.
- The figures of periods longer than one hour still count the events of a lost table, until they expire; its lists do not show them.

### Restoring without Docker

The order and the reasons are the same as [above](#restoring). Install as described in [Without Docker](#without-docker), with **the version that made the backup**, until both databases
exist. They must be empty, without a single table. Take the saved `.env`, and give both databases the passwords in it. Then, in place of `migrate` and before `laradar-drain` starts
for the first time:

```bash
sudo -u postgres pg_restore --dbname=laradar --single-transaction <laradar.dump
install --directory --owner=clickhouse --group=clickhouse --mode=0750 /var/lib/clickhouse/backups
install --owner=clickhouse --group=clickhouse --mode=0640 laradar-1.zip /var/lib/clickhouse/backups/
clickhouse-client --password --query="RESTORE DATABASE laradar FROM File('laradar-1.zip')"
sudo -Hu laradar php artisan migrate --force
```

A copy of the spool goes back with `cp -a /path/of/the/copy/. /var/lib/laradar/spool/`, and then `chown -R laradar:laradar /var/lib/laradar/spool`.

**If only ClickHouse is lost, or if it lacks tables,** and you have no backup of it, stop `laradar-drain`. If the database itself is gone, make it again with the first command. The second answers
`DELETE` and a number. The third lets [alerts](#alerts) learn again which exceptions are known. Leave it out if only some tables are missing:

```bash
clickhouse-client --password --query="CREATE DATABASE laradar"
sudo -u postgres psql --dbname=laradar --command="DELETE FROM migrations WHERE migration ~ 'events|rollup|receipts|user_details'"
sudo -u postgres psql --dbname=laradar --command="UPDATE alert_settings SET new_since = NULL"
sudo -Hu laradar php artisan migrate --force
supervisorctl start laradar-drain
```

If the user `laradar` of ClickHouse is gone as well, make it again as in [The databases](#the-databases), with the password in `.env`.

## Retention

- `LARADAR_RETENTION_DAYS` is a whole number from 1 to 90, for all environments. `drain` applies it when it starts.
- **Lowering it deletes the older events for good,** within a short time after `docker compose up -d`, or without Docker after the commands below [Settings](#settings).
- Raising it brings nothing back. It only keeps longer what is still there.
- Events leave a whole day at a time, so up to a day later than the number says.
- The record of which batches arrived is always kept for 90 days. It holds no content, only counts and times.

## Watching it

```bash
docker compose ps                                       # app, postgres and clickhouse must be "healthy"
docker compose exec app php artisan laradar:status      # what waits, what is in quarantine, whether both databases answer
docker compose logs --since 1h drain                    # or app, or notify
docker compose restart drain                            # restarts one part alone
```

**Without Docker:**

```bash
supervisorctl status                                    # laradar-drain and laradar-notify must be RUNNING
systemctl status nginx php8.4-fpm postgresql clickhouse-server
sudo -Hu laradar php artisan laradar:status             # in /srv/laradar
tail storage/logs/laravel-*.log                         # of drain, of notify and of the pages
curl --head https://laradar.example.com/up              # 200 while nginx and PHP answer. It asks neither database
```

- `laradar:status` ends with status 1 if a database does not answer, ClickHouse lacks tables or views, the disk of the spool is almost full, or the spool or its free space cannot be read,
  so a monitoring tool can call it. It says something about tables and the disk only when there is something wrong.
- Every page shows a **banner** once the oldest batch has waited for more than five minutes, or when something is in quarantine.
  Once a batch has waited for 30 seconds, or while something is in quarantine, it also says if ClickHouse lacks tables or views, or if the disk of the spool is almost full.
- `laradar:status` also says when `notify` last looked at everything, or `never`. That never changes the status with which it ends, because no event depends on it. If somebody has asked for
  [alerts](#alerts) and that was more than ten minutes ago, the banner says so too.
- **`drain` and `notify` end every hour and are started again. That is no fault,** and neither is a growing number of restarts. They have no health check:
  `laradar:status` tells how they do.

| What is stopped | What you see | What happens to events |
| --- | --- | --- |
| `drain` | Pages work, new events are missing, then the banner | They wait in the spool |
| `notify` | No alert is sent, and the banner says since when | Nothing. All of them are stored and shown |
| `clickhouse` | Pages say that the figures are unavailable, then the banner | They are accepted and wait in the spool |
| `postgres` | No page opens. The watcher logs `503` | They wait on the servers of your apps. What was accepted is still stored |
| `app`, or the whole server | Nothing answers | They wait on the servers of your apps |
| A watcher | "Last event" on Home grows old | They wait on that server |

**How long an app's server can hold its events:** up to 250,000 files or 5 GB, whichever comes first. At ten requests or jobs a second that is
estimated at 7 hours, at 100 a second at 40 minutes. Afterwards new events are lost. The README of laradar-beacon, *Limits*, has both settings.

## A stuck batch

`drain` stores batches in order. If ClickHouse refuses one for a reason that Laradar does not know, it is tried again for ever, and everything
behind it waits. Nothing is lost, but nothing new appears either.

**You see it** in the log of `drain`, which repeats one line with the same `drain_batch`:

```text
Could not drain the spool. Nothing is lost: the same batch is tried again. {"drain_batch":"…","code":395,…}
```

First exclude the ordinary causes: does ClickHouse answer and have its tables (`laradar:status` says both), does it have memory (code `241`) and disk space (code
`243`), and has `migrate` run? Code `60` (`UNKNOWN_TABLE`) is a missing table: ask `laradar:status` which one.
Those pass by themselves once they are repaired. The line `ClickHouse lacks tables or views of Laradar` is not a stuck batch: see
[Restoring](#restoring). If only this one batch is refused, move it aside:

1. Stop `drain`. **Never move anything while it runs.**

   ```bash
   docker compose stop drain
   ```

2. Move the directory that the log names. It goes through `app`, which sees the same spool:

   ```bash
   ID=the-drain-batch-of-the-log
   docker compose exec app mv "storage/spool/sealed/${ID:?}" storage/spool/quarantine/
   ```

   Without Docker, as the user of Laradar, so that the owner stays the same:

   ```bash
   sudo -Hu laradar mv "/var/lib/laradar/spool/sealed/${ID:?}" /var/lib/laradar/spool/quarantine/
   ```

3. Start it again. What waited behind is stored now.

   ```bash
   docker compose start drain
   ```

Nothing in that directory may be changed: it also records which part of it is stored already. The banner stays until it is [replayed](#replaying-quarantine).

**After a failed insert, charts can show too little or too much** for the hours of that batch until it is stored: too much between the moment when missing
events are sent again and the repair of the summary. If you move it aside, they stay wrong until you replay it, for every app of its environments.
**So replay it once the reason is gone, and do not delete it before that has succeeded.** Nothing else makes those hours again.

**An earlier statement is still running.** After a failure, `drain` sends nothing until ClickHouse has ended what it was sent before, and says so:

```text
ClickHouse still works on an earlier statement, or on a deletion from the summary, and the drainer waits for it. … {"drain_batch":"…","query_id":"laradar-drain:…","elapsed":…}
```

This ends by itself. If it does not, end the statement that the line names, and Laradar goes on by itself. With `mutation` in place of `query_id` it
is a deletion, of `drain` itself or of an environment that somebody deleted, and `error` says why it cannot finish:

```bash
docker compose exec clickhouse clickhouse-client --host=clickhouse --query="KILL QUERY WHERE query_id = 'the-query-id-of-the-log'"
docker compose exec clickhouse clickhouse-client --host=clickhouse --query="KILL MUTATION WHERE table = 'event_rollups' AND mutation_id = 'the-mutation-of-the-log'"
```

The repair deletes a part of the summary from which charts are drawn. That takes seconds with 4 GB for ClickHouse. With less, and a long retention, it can take
minutes. Laradar waits for it, and accepted events wait meanwhile: **give ClickHouse at least 4 GB.**

For this, Laradar's user of ClickHouse must be able to read `system.processes` and `system.mutations`. The user that `compose.yaml` sets up can, and so can that of
[Without Docker](#the-databases), by its last two grants. If yours cannot, the log of `drain` says so when it starts: new batches are stored, but after a failed insert everything waits until it can.

**`Rows of a drain batch are not recognised`** means a fault of Laradar. The batch is in quarantine: please report it before you replay it.

**After a power cut** ClickHouse may have a damaged part that it loads but cannot read. Then the same batch repeats with an error such as
`CHECKSUM_DOESNT_MATCH`, whose message in ClickHouse's own log names the table and the part. `ALTER TABLE … DETACH PART '…'` puts it aside. What only
that part held is missing from then on. The waiting batch is stored again.

## Replaying quarantine

Quarantine holds accepted events that could not be stored: whole batches that ClickHouse refused, and records that Laradar could not read, such as
those of a newer laradar-beacon. Unreadable records wait one by one, and the rest of their batch is stored. If they would take more than 1 MB, and more
than four times the batch as it was sent, the whole batch waits instead, **with the records in it that can be read.** A replay helps **once the reason is gone**: after an upgrade, or after ClickHouse was repaired.

```bash
docker compose exec drain php artisan laradar:drain --retry-quarantined     # with Docker
sudo -Hu laradar php artisan laradar:drain --retry-quarantined              # without, in /srv/laradar
```

- `drain` acts on it within seconds. `laradar:status` then shows what is left in quarantine. What is refused again as bad data, or still cannot be
  read, goes back there. Nothing is lost by trying.
- **One kind does not go back:** if ClickHouse refused a batch in one of the views that fill Laradar's summary, its replay waits in `drain`, with everything behind it,
  until the cause is repaired. The log then repeats one line with the same `drain_batch`. That points to a fault of Laradar: please report it, and until it is
  repaired [move the batch aside](#a-stuck-batch).
- **New events wait until the replay is done.** With 4 GB for ClickHouse, 100 whole batches take a few minutes, and about 18 with 90 days of
  history. That is an estimate from small batches of 2,000 events, so large ones take longer. New events are accepted meanwhile, and nothing is lost.
- Free space is checked once before a replay, not before each part of it. On an almost full disk, the replay of a very large quarantine can stop `drain` until you free
  space. Nothing is lost.
- **A batch that you moved there by hand does not go back by itself.** The replay puts it where it was, and if its reason is not gone, everything waits behind it again.
  Watch the log of `drain`, and if it repeats that `drain_batch`, take the steps of [A stuck batch](#a-stuck-batch) once more.
- What was stored already is recognised and not stored twice, however late the replay is.
- Events older than 90 days are skipped, and those older than your retention are deleted soon after.

## Purging quarantine

**Quarantine never expires,** and it holds events as they were sent, possibly with personal data. What can never be stored has to be deleted by
hand. **This is for good.** Try a [replay](#replaying-quarantine) first.

**Do not delete a whole batch that you moved there by hand.** Its repair may have been cut short, and then the charts of its hours stay too low for every app of
its environments. Only a replay that succeeds makes them right, and it leaves nothing to delete. While the reason remains, leave the batch where it is.

```bash
docker compose stop drain
docker compose exec app ls storage/spool/quarantine storage/spool/quarantine/records
docker compose exec app rm storage/spool/quarantine/records/NAME.set-aside     # the records of one batch
docker compose exec app rm -r storage/spool/quarantine/ID                      # a whole batch, of all apps in it. Not one that you moved there
docker compose start drain
```

Never delete the directory `records` itself, nor anything elsewhere in the spool. If a batch was stored in part before it was refused, that part stays and expires with
your retention.

### After deleting an environment

Its events in quarantine stay. The names of the files begin with the id of the environment, so **note the id before you delete it**: it stands in the address of its
pages, after `/environments/`. Afterwards:

```bash
ENVIRONMENT=the-id-you-noted
docker compose stop drain
docker compose exec app sh -c 'rm -f -- storage/spool/quarantine/records/"$1"_*' sh "${ENVIRONMENT:?}"
docker compose exec app sh -c 'for d in storage/spool/quarantine/*-*; do echo "$d"; ls "$d" | grep -v "\.stored$"; done'
```

The last command lists the whole batches with their files. If there are none, it says `No such file or directory`.

- **Every file of one begins with that id:** delete that directory with `rm -r` as above.
- **There are other ids as well:** it also holds events of other environments. **Leave it as it is, and never delete single files from it.** [Replay](#replaying-quarantine) it once
  the reason is gone. The rows of the deleted environment are then stored where nobody can see them, and expire within 90 days.

Then `docker compose start drain`.

## Removing an environment

Its owner deletes it on its settings page. It disappears at once, but removing the stored events can take up to 90 days. Stop its watcher and set `LARADAR_ENABLED=false` in the app:
otherwise the watcher keeps everything and is refused with `401`. Look at [quarantine](#after-deleting-an-environment) as well.

## When events can still be lost

An accepted event survives the failure of any one part, but not of the disk it lies on. If ClickHouse is killed or fails in the middle of an
insert, Laradar looks at what was stored before it sends anything again, and adds only what is missing. Events are lost when:

1. **The app's server reaches a limit** while nothing is sent: 250,000 files, 5 GB, or less than 1 GB free. New events are discarded, and the app's log says so.
2. **The app cannot write its file,** because of permissions or a full disk. The app's log says so.
3. **The PHP process is killed** before it has written: by `kill -9`, for want of memory, or by `SIGTERM` where nothing handles it. That loses what it recorded last, usually under five seconds.
4. **The app's server loses power or its disk,** or a container goes that has no persistent volume. If Laradar accepts a large
   batch but never answers, the watcher waits for up to about ten minutes, and a power cut in that time can also lose what the app recorded meanwhile.
5. **An event is older than 90 days** when it is stored at last.

Releases up to 0.3.6 could lose the events of one insert if ClickHouse was killed within a few milliseconds of it, without a word in the log.
They do not come back.

## Upgrading

**The server first, then laradar-beacon in your apps.** An older server puts the newer kinds of records in quarantine, and a batch with many of them whole. Your apps hold their events while
Laradar is away.

1. [Back up](#backups) PostgreSQL and `.env`, and keep the old `compose.yaml`. **An older version cannot run on the data of a newer one.** If you have to
   go back, use that old `compose.yaml` with that backup, as in [Restoring](#restoring), and start it with `docker compose up -d --remove-orphans`. Without
   that option the container of a part that the older version does not have, such as `notify`, goes on. Users, teams, environments and tokens that changed since
   the backup are lost then, and apps with a newer token are refused. **Before you go back to an older version,** stop `drain`, then see that
   `laradar:status` shows nothing waiting and nothing in quarantine. If batches still wait, start it again and let it finish first. Whether an older version works with the newer tables of ClickHouse has
   not been tried.
2. Set `VERSION` and `RELEASE` again as at the top of this guide, with the new version: a new shell does not know them any more. Then repeat the first `curl`
   command of [First steps](#first-steps) in the directory of the install, which replaces `compose.yaml`. **Not the second one:** it would overwrite your `.env`.
   Compare the `compose.env.example` of the new version with your `.env` for new settings. **If anything below `networks` has changed, type
   `docker compose down` first,** without `--volumes`. Otherwise the containers no longer find each other: pages answer `500`, and sending `503`.
3. Then, in this order. If one fails, the rest is not run:

   ```bash
   docker compose pull &&
   docker compose up -d --wait postgres clickhouse &&
   docker compose run --rm app php artisan migrate --force &&
   docker compose up -d &&
   docker compose exec drain php artisan laradar:drain --retry-quarantined
   ```

   `migrate` returns at once. From 0.1.0, ClickHouse then builds an index over the events that are already stored, in the background. Until it is
   done, the page of one request or job is slower for those events, and shows the same.

   The last one stores what the older version could not read. If you once moved a batch to quarantine by hand, it is tried again as well: see
   [Replaying quarantine](#replaying-quarantine).
4. Then in each app:

   ```bash
   composer require laradarapp/laradar-beacon:^0.2
   php artisan optimize          # if its configuration is cached. Do not leave it out then
   php artisan queue:restart     # and Horizon or Octane, if it uses them
   ```

   Then restart `laradar:watch`. It takes the version of the watcher that belongs to the package.

   The first line names the version, because `composer update` keeps an app on 0.1: while the first number of a version is 0, Composer does not go
   to a higher second one by itself. Within 0.2, `composer update laradarapp/laradar-beacon` is enough.

   From Laradar 0.3.0, pages say what ran a query or another event, which attempt of a job it was, which server handled it, and the stack trace of
   an exception. All four are recorded by laradar-beacon 0.2.0 and later. Events of an older package stay as they are, and the pages say
   "Not recorded" for them.

A watcher that runs as a service of its own is upgraded by itself: replace its program and restart it.

### Upgrading without Docker

The first and the last of the four points above are the same. In place of the second and third, in `/srv/laradar` and with `VERSION` set to the new version:

```bash
supervisorctl stop laradar-drain laradar-notify &&
sudo -Hu laradar git fetch --tags &&
sudo -Hu laradar git checkout "v$VERSION" &&
sudo -Hu laradar composer install --no-dev &&
sudo -Hu laradar npm ci &&
sudo -Hu laradar npm run build &&
sudo -Hu laradar php artisan migrate --force &&
sudo -Hu laradar php artisan config:cache &&
systemctl reload php8.4-fpm &&
supervisorctl start laradar-drain laradar-notify &&
sudo -Hu laradar php artisan laradar:drain --retry-quarantined
```

- **Apps go on sending meanwhile.** When this was run with traffic from 0.3.8 and from 0.2.0, whose upgrade changes tables, every batch was answered with `202`, and afterwards every event was
  there once. Without `process_control_timeout` in the pool, a batch in the moment of the reload got `502`. The watcher keeps a batch on every answer but `202`, and sends it again. What PHP had
  written of it stays in `/var/lib/laradar/spool/tmp`. Nothing in there was ever accepted, so what is older than a day may be deleted:
  `find /var/lib/laradar/spool/tmp -type f -mtime +0 -delete`.
- **If you do not run `laradar-notify`,** leave its name out of both lines. Otherwise the first one fails, and nothing after it is run.
- **Both workers stop first,** because each runs for an hour and would otherwise load parts of the new code into the old. Accepted events wait. If your deploy tool restarts its
  workers only at the end, that works too, and was run.
- If a line fails, nothing after it is run and both stay stopped. Repair the cause and type it again, or start them again: what was accepted waits, but the disk of the spool fills.
- `npm run build` takes the files of the pages away for a few seconds. A page that is opened then may stay empty until it is loaded again.
- **If the new version installs another ClickHouse,** its [list of packages](#the-packages) names it. Do this before the commands above. It restarts ClickHouse, and events wait:

  ```bash
  CLICKHOUSE=the-version-there
  apt-get update
  apt-get install -y --allow-change-held-packages \
      clickhouse-server=$CLICKHOUSE clickhouse-client=$CLICKHOUSE clickhouse-common-static=$CLICKHOUSE
  apt-mark hold clickhouse-server clickhouse-client clickhouse-common-static
  ```
- To go back, check out the old tag in the same way, with the backup, as in [Restoring](#restoring).

## Versions

- Laradar, laradar-beacon and laradar-watcher have versions of their own.
- `compose.yaml` names the exact versions of PostgreSQL and ClickHouse, and [Without Docker](#the-packages) those of their packages. **Do not change them yourself.** They change with a
  release of Laradar, which was tested with them.
- ClickHouse is 26.12 for now, because that is what Laradar is tested on. A later release moves to a version with long-term support, once the tests have run on it.

## Limits

- One server. Laradar cannot be spread over several.
- A batch may have 9 MiB. The watcher keeps to it; a proxy in between has to allow it.
- On a line slower than about 131 kbit/s a large batch that compresses badly may never arrive. Whoever sends more slowly than
  that is cut off, and whoever sends nothing after 30 seconds. The price of allowing such slow lines: a large body at just that speed holds a web thread for
  about ten minutes, and a page that hangs is stopped only after 700 seconds.
- While every PHP thread is busy, `/up` does not answer, and a batch that waited for more than 30 seconds can be refused with `408`. The watcher keeps it and sends
  it again: when this was measured, the batch came 56 seconds late and nothing was lost.
- The two points before this one are about the image. With nginx, a slow line holds no PHP worker and there is no least speed, and a page that hangs is stopped after 120 seconds: see
  [PHP-FPM and nginx](#php-fpm-and-nginx).
- The watcher reaches Laradar through an outgoing proxy only if `LARADAR_PROXY` names it, and only through an HTTP proxy. It
  accepts only certificates of public authorities, and from laradar-watcher 0.2.1 also of those in the file that `LARADAR_CA_FILE` names.
- What the package cannot record stands in the README of laradar-beacon, *Settings for what is recorded* and *What is never recorded*.
- The pages are made for a desktop screen.

## Not shown yet

The points about the image go once each was shown with the released one.

**Without Docker:**

- **Debian 13, and a server with an arm64 processor.** All commands were run on Ubuntu 24.04 and x86_64 only. The lines that Debian leaves out were not tried there.
- **`laradar-notify` under Supervisor or systemd.** The command was run by hand. Its entries were written after those of `laradar-drain`, which were run.
- **A certificate from certbot, and its renewal.** The site was run with a certificate of an own authority. So was Caddy, which did not have to fetch one.
- **Any deploy tool.** Their steps were typed in their order, but none of the tools was used.
- **Another PostgreSQL than 18, or a database on another server.**
- **A power cut.** The server was restarted with events waiting in the app and in the spool, and every one was stored once.

**With Docker:**

- **`notify` in its container:** an upgrade that adds it, `docker compose stop notify`, and `--scale notify=0`. The command itself was run without one.
- **A Linux server with an arm64 processor.** The image was run on arm64 in Docker on a Mac only.
- **XFS below the volumes.** The server had ext4.
- **A proxy on a Linux server, outside of Docker,** and the address of the gateway that it seems to come from. This was shown on the Mac.
- **Limits of their own for two visitors over IPv4** who come from two other machines.
- **A name in your own network that does not end in `.internal`,** and an IP address as the address of Laradar.
- **The renewal of the authority** that Laradar makes for such a name, before its ten years are over.
- **Two installs on one server.**
- **A server whose kernel was started without IPv6.** The network of Laradar asks for it. With IPv6 only switched off by `sysctl`, everything starts.
- **A power cut.** No plug was pulled. With 0.3.7, ClickHouse and `drain` were killed in 365 counted rounds, most of them at the moment at which earlier
  releases lost events, and every event was stored and counted exactly once. So it was after the damage that a power cut can leave in ClickHouse's record of
  inserts, made by hand five times. That is not a power cut: what the system had not yet written to the disk survives a kill.
