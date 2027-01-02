# Security policy

## Supported versions

Until 1.0, only the newest release gets security fixes. They come as a new release, so [upgrade](GUIDE.md#upgrading) to get them.

## Reporting a vulnerability

**Please do not open a public issue.** Report it privately on GitHub: open the
[Security tab](https://github.com/laradarapp/laradar/security) of this repository and choose "Report a vulnerability". If that choice is not shown, open an issue that only
asks for a private way to report, without any detail of the fault.

Please include:

- the version of Laradar, and how it is installed
- what somebody can do with it, and what they need for that, such as an account, a role in a team or an ingest token
- how to reproduce it, as short as possible
- log lines or settings that matter, **without** `APP_KEY`, passwords, tokens or the data of real people

Laradar is a small project. Reports are read and answered as time allows.

A fault in what an app records, or in how it is sent, belongs to [laradar-beacon](https://github.com/laradarapp/laradar-beacon/security) or
[laradar-watcher](https://github.com/laradarapp/laradar-watcher/security). If you are not sure, report it here.

## In scope

- **Ingest:** the address that accepts events, its tokens, and how accepted data is read and stored
- **The boundary between teams:** reading or changing anything of an environment or team without being a member, or doing as a member what only owners may
- **Accounts and sessions:** login, two-factor login, password resets and invitations
- **The release:** the image `ghcr.io/laradarapp/laradar` and the published `compose.yaml`

## What is up to you

- **HTTPS, and any proxy in front,** set up [as the guide describes](GUIDE.md#address-certificates-and-a-proxy). Plain HTTP is for a trial only.
- **Secrets:** `APP_KEY` and the rest of `.env`, backups, and the ingest tokens. Replace a token that became known on its environment's page.
- **PostgreSQL and ClickHouse must not be reachable from the internet.** The published `compose.yaml` opens no port for either.
- **Who is an owner.** Owners see the link of every invitation of their team. See [Users](GUIDE.md#users).
- **The server itself,** its updates, and who can use Docker on it.
