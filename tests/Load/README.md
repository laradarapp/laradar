# Load test

Shows whether one install sustains **6,000 events a second**: 100 million events a day, at five times the average.

```bash
bash tests/Load/run.sh        # one minute to settle, then five minutes measured
bash tests/Load/run.sh 60     # a trial that measures 60 seconds
```

`run.sh` starts a web process and **one** drainer, with a spool in a temporary directory. The events go into a
database of the run's own, `laradar_load_…`, on the PostgreSQL and ClickHouse servers of the `.env` file, and both
are dropped afterwards. `send.php` plays 20 app hosts. Each sends one gzip batch of 3,100 new request records every
10 seconds through `POST /api/v1/ingest`: 6,200 events a second together.

## The rule

It was fixed before the first run and is never changed after seeing a result. A run passes if:

- **(a)** at least 6,000 events a second were confirmed with `202` over the measured time;
- **(b)** the backlog does not grow. In the last 30 seconds, the most batches seen waiting are at most **10** above
  the most in the first 30 measured seconds, and the age of the oldest is at most **5 seconds** above it. That is
  one drain batch and a few passes of the drainer, which is noise on a healthy system. A drainer that is more than
  about 2% too slow still fails, because the run sends 600 batches in five minutes;
- **(c)** the stored rows, the events in the hourly summary and those in the receipts all equal the events confirmed.

A batch that is answered with anything but `202`, or a drainer that ends early, also fails the run.
