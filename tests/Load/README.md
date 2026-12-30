# Load test

Shows whether one install sustains **6,000 events a second**: 100 million events a day, at five times the average.

```bash
bash tests/Load/run.sh        # one minute to settle, then five minutes measured
bash tests/Load/run.sh 60     # a trial that measures 60 seconds
```

`run.sh` starts a web process and **one** drainer, with a spool in a temporary directory. The events go into a
database of the run's own, `laradar_load_…`, on the PostgreSQL and ClickHouse servers of the `.env` file, and both
are dropped afterwards. `send.php` plays 20 app hosts. Each sends one gzip batch of 3,100 new records every
10 seconds through `POST /api/v1/ingest`: 6,200 events a second together.

## The mix

It was fixed before the first run with it, and like the rule it is never changed after seeing a result. Every batch
holds all 13 types:

| query | cache_event | request | log | job_attempt | queued_job | outgoing_request | user | notification | mail | exception | command | scheduled_task |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1,240 | 620 | 310 | 310 | 155 | 124 | 93 | 62 | 47 | 46 | 31 | 31 | 31 |

Every `user` record has an id of its own, because ClickHouse keeps one row for each user and equal ones would
collapse. These 62 users make 62 of the requests, and 31 of them meet an exception. The other requests are those of guests.

## The rule

It was fixed before the first run and is never changed after seeing a result. A run passes if:

- **(a)** at least 6,000 events a second were confirmed with `202` over the measured time;
- **(b)** the backlog does not grow. In the last 30 seconds, the most batches seen waiting are at most **10** above
  the most in the first 30 measured seconds, and the age of the oldest is at most **5 seconds** above it. That is
  two drain batches and a few passes of the drainer, which is noise on a healthy system. A drainer that is more than
  about 2% too slow still fails, because the run sends 600 batches in five minutes;
- **(c)** for each type, the stored rows and the events in the hourly summary equal the events confirmed, and the
  receipts equal all of them together. The summary is compared by source: queued jobs and attempts share one, the
  requests and exceptions of signed-in users are in a second one as well, and `user` records are in none.

A batch that is answered with anything but `202`, or a drainer that ends early, also fails the run.

## Recorded result

**The result below is for a batch of request records only. The one for the mix above is still owed.**

Measured on 30 December 2026 on an Apple M4 (10 cores, 16 GB, macOS 27.2.1) with PHP 8.4.29, ClickHouse 26.12.11.7 and
PostgreSQL 18.7. Both servers ran natively on that machine, which was also used for other work at the time. No other
ClickHouse version was measured.

**Two full runs were made. The first failed rule (b), the second passed.**

| | Run 1: failed | Run 2: passed |
| --- | --- | --- |
| Load average, seen a few times around or during the run | 28 to 37 | 11 to 41 |
| (a) events a second, over 300 seconds | 6,179 | 6,200 |
| (b) most waiting and oldest, first 30 seconds measured | 3 batches, 1 s | 3 batches, 1 s |
| (b) the same, last 30 seconds | **65 batches, 31 s** | 3 batches, 1 s |
| (c) events confirmed, and rows, summary and receipts | 2,232,000, all equal | 2,232,000, all equal |

The most batches waiting, and the age of the oldest, in each 30 seconds:

| Seconds | Run 1 | Run 2 |
| --- | --- | --- |
| 0 to 30 | 20, 10 s | 3, 1 s |
| 30 to 60 | 9, 4 s | 3, 1 s |
| 60 to 90 | 3, 1 s | 3, 1 s |
| 90 to 120 | 7, 3 s | 6, 3 s |
| 120 to 150 | 4, 2 s | 3, 1 s |
| 150 to 180 | 5, 2 s | 4, 2 s |
| 180 to 210 | 5, 3 s | 8, 4 s |
| 210 to 240 | 3, 2 s | 9, 5 s |
| 240 to 270 | 3, 1 s | 3, 1 s |
| 270 to 300 | 14, 7 s | 3, 1 s |
| 300 to 330 | 39, 20 s | 3, 1 s |
| 330 to 360 | 65, 31 s | 3, 1 s |

So this machine can sustain the rate, but did not in every run. The backlog of run 1 began in its last minute and a
half. Just after it, other programs were using most of the processor and about 57,000 disk operations a second. That
is the likely cause, but it was not measured during the run. In run 2 the drainer used about 11 seconds of processor
time in its first four minutes, so it was mostly waiting.
