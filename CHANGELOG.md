# Changelog

What changed in each release of Laradar, for those who run it. [The guide](GUIDE.md#upgrading) explains how to upgrade. Read "Upgrading" of
every version between yours and the new one. laradar-beacon and laradar-watcher have versions and changelogs of their own.

## 0.4.0 - 2027-01-02

### Added

- Alerts by mail: about new exceptions, failed jobs, failed scheduled tasks, 5xx responses and apps that fall silent, and about the install itself. Each person switches them on for an
  environment on its settings page, and the page *Alerts* lists what was found. [The guide](GUIDE.md#alerts) explains how each is judged.
- `php artisan laradar:notify`, which looks for these problems every minute. In `compose.yaml` it is the service `notify`.
- `laradar:status` says when alerts were last checked, and a banner warns those who rely on them if that is too long ago.
- The guide explains a second way to install Laradar: [without Docker](GUIDE.md#without-docker), as a clone behind nginx and PHP-FPM, with its two workers under Supervisor or systemd.

### Fixed

- The web process and the drainer can run as two users of one group: every directory of the spool keeps the group of the one above it. Before, `laradar:status` and the
  banner could fail because one of the two may not read quarantine.

### Upgrading

- There is one more process. With Compose it starts by itself. Without it, whoever wants alerts adds `laradar:notify` [beside the drainer](GUIDE.md#the-workers).
- There is one new setting, `LARADAR_OPERATOR_EMAIL`, and it is optional.
- The new migrations are of PostgreSQL only, and take no time. **They need PostgreSQL 15 or later.** `compose.yaml` has 18.
- Going back to an older version with Compose needs `docker compose up -d --remove-orphans`, or the container of `notify` stays.
- Nobody gets a mail until they ask for it.

## 0.3.9 - 2027-01-02

Goes with laradar-beacon 0.2.3 and laradar-watcher 0.2.2.

### Changed

- No program in the four containers can gain more rights than it started with (`no-new-privileges` in `compose.yaml`).

### Fixed

- After a failed insert, `drain` no longer logs a warning and waits five seconds for a statement that ClickHouse has just finished. Nor does
  it repeat a finished repair for that reason, which was harmless but kept new events waiting.

## 0.3.8 - 2027-01-02

Goes with laradar-beacon 0.2.3 and laradar-watcher 0.2.2.

### Changed

- Changing somebody's role in a team asks for confirmation first.

### Fixed

- A stack trace shows the whole class and path of each call.
- Copying a token, a link or recovery codes says what was copied, and a notice stays while the pointer or the focus is on it.
- The pages are easier to use with a keyboard or a screen reader: the focus is easier to see and moves along with the page, and links, columns and the
  numbers of a chart have names.

### Upgrading

- There is no new setting and no migration.

## 0.3.7 - 2027-01-02

Goes with laradar-beacon 0.2.3 and laradar-watcher 0.2.2.

### Added

- A query or an outgoing request in the timeline of an execution opens in place: the whole statement or the host, this run, and the figures of its
  group over the period.

### Changed

- After a failed insert, and when quarantine is replayed, Laradar first looks at what ClickHouse has stored, sends only what is missing, and makes the
  affected hours of the charts again. New events are accepted meanwhile, and wait.

### Fixed

- **Releases up to 0.3.6 could lose the events of one insert if ClickHouse was killed within a few milliseconds of it,** without a word in the log.
  Events lost in this way do not come back.
- A batch that was stored in part and replayed after more than 1,000 newer inserts could be stored and counted twice in part.

### Upgrading

- There is no new setting and no migration.
- ClickHouse needs at least 4 GB of memory, as before. With less, the repair after a failed insert can take minutes.
- If you run ClickHouse with a user of your own, it must be able to read `system.processes` and `system.mutations`. The user that `compose.yaml` sets up can.
- Replay a batch that you moved to quarantine by hand once its reason is gone, and do not delete it. Until then the charts of its hours can be wrong. See
  [A stuck batch](GUIDE.md#a-stuck-batch).
- Before you go back to an older version, let `drain` finish, and see that nothing waits and nothing is in quarantine.

## 0.3.6 - 2027-01-01

Goes with laradar-beacon 0.2.3 and laradar-watcher 0.2.2.

### Added

- Limits against guessing: 50 failed logins in ten minutes from one network, and 20 wrong two-factor codes a day for one account. Recovery codes still work then.
- One person can send at most 20 invitations an hour.
- Every page sends security headers. Other sites cannot show Laradar in a frame, and browsers do not store the pages of somebody who is signed in.

### Changed

- Waiting batches are stored in turns between environments, so one with a large backlog no longer holds up the others.
- `drain` stops taking new batches while the disk of the spool has less than 256 MB free, and goes on by itself once there is room. `laradar:status` and the
  banner say so. Before, a full disk could stop it in the middle of a batch.
- If the unreadable records of a batch would take too much space one by one, the whole batch waits in quarantine.

### Fixed

- The open invitations of an owner end when that owner leaves, is removed or becomes a member. Before, their links went on working.
- The values of a failed PostgreSQL query, such as addresses and hashes, no longer reach the log.
- `laradar:status` and the banner tell missing tables from missing views.
- A very long log context shows its beginning only, and hover texts say where a long text was cut.
- Several clicks on a period no longer lose a search that is still loading.

### Upgrading

- `LARADAR_SPOOL_MIN_FREE_BYTES` below 512 MB now counts as 512 MB.
- **Over HTTPS, browsers now refuse plain HTTP for this host name for a year.** Do not upgrade an install that you want to move back to plain HTTP under the same name.
- `laradar:status` also ends with status 1 if the disk of the spool is almost full, or its free space cannot be read.
- laradar-beacon 0.2.3 and laradar-watcher 0.2.2 close the directory of waiting events to other users of the app's server. Read
  [Shared file permissions](GUIDE.md#shared-file-permissions) before you update an app.

## 0.3.5 - 2027-01-01

No new laradar-beacon or laradar-watcher.

### Changed

- A row that opens in place shows its shape while it loads.

## 0.3.4 - 2027-01-01

Goes with laradar-beacon 0.2.2 and laradar-watcher 0.2.1.

### Added

- A log line in the timeline of an execution opens in place and shows the whole message and its context.
- The guide explains how to run Laradar under [a name in your own network](GUIDE.md#a-name-in-your-own-network), with a certificate of its own authority. The
  app's server needs the two versions above for that.

### Changed

- Pages no longer flash while they load. Another period, order or search keeps the earlier figures on the page until the new ones arrive.

## 0.3.3 - 2027-01-01

No new laradar-beacon or laradar-watcher.

### Added

- `laradar:status` and the log of `drain` name the tables and views that ClickHouse lacks, and the banner says that some are missing. The guide explains how to
  create them again.

### Fixed

- If a view was lost while `drain` ran, events were stored without being counted in the charts. `drain` now looks about once a minute, and stores nothing more
  until the view is back.
- The figures of an execution have the room that their text needs, and columns keep their width when they are sorted.

### Upgrading

- `laradar:status` now ends with status 1 if tables or views are missing.

## 0.3.2 - 2027-01-01

No new laradar-beacon or laradar-watcher.

### Fixed

- The columns of the event tables are as wide as what they hold, and the list in an open row has headings.
- The labels below a chart no longer overlap, and the names of jobs on the Overview have more room.

## 0.3.1 - 2027-01-01

Goes with laradar-beacon 0.2.1 and laradar-watcher 0.2.0, which can reach Laradar through an HTTP proxy (`LARADAR_PROXY`).

### Changed

- The page of one user shows requests and exceptions in two tabs.
- Mails have the look of the pages.

### Fixed

- Choosing another period no longer drops a search or filter that is still loading.
- After a failed request, the search box shows the search that the page belongs to.

## 0.3.0 - 2027-01-01

Goes with laradar-beacon 0.2.0 and laradar-watcher 0.1.1.

### Added

- Exceptions, commands, scheduled tasks, mail, notifications and cache keys open in place, and each has a page of its own.
- A page for each user of your app, with their requests and exceptions.
- What ran a query or another event, and what a route, job, command or task runs.
- The stack trace of an exception, the number of a job's attempt, and the server that handled an execution.
- A queued job leads to its attempts, and an attempt to what queued it. Log lines and the events of a timeline lead on as well.
- Log lines can be filtered by level.

### Upgrading

- `migrate` adds columns to the event tables.
- Callers, attempt numbers, servers and stack traces are recorded by laradar-beacon 0.2.0 and later. Older events say "Not recorded".
- Upgrade the server first, then the package, which needs `composer require laradarapp/laradar-beacon:^0.2`.

## 0.2.0 - 2026-12-31

No new laradar-beacon or laradar-watcher.

### Added

- Requests, queries, outgoing requests and jobs open in place to show their latest events, and each route, query, host and job has a page of its own.
- A page for one request, job attempt, command or scheduled task, with a timeline of what happened in it.
- Queries and outgoing requests name what ran them.
- A light and a dark theme, or that of the system.

### Changed

- A new look for all pages, with the environments and event pages in a sidebar.
- The Overview shows activity, exceptions and jobs, and charts say what each bar and point stands for.

### Fixed

- The labels of the image describe Laradar, and no longer its base image.

### Upgrading

- `migrate` returns at once. ClickHouse then builds an index over the stored events in the background. Until it is done, the page of one execution is
  slower for those events.

## 0.1.0 - 2026-12-31

The first release, with laradar-beacon 0.1.0 and laradar-watcher 0.1.0.

- Receives the events of Laravel apps and keeps them on disk until ClickHouse has stored them. Batches that are sent again are recognised, and what cannot be
  stored waits in quarantine until it is replayed.
- Pages for requests, queries, outgoing requests, exceptions, cache, logs, jobs, commands, scheduled tasks, mail, notifications and users, and an Overview of each environment.
- Teams with owners and members, invitations, two-factor login, and a password reset by mail.
- `laradar:status` and a banner that warn when events wait or are in quarantine, and a retention of 1 to 90 days.
- An image for x86_64 and arm64, a Compose file, and a guide.
