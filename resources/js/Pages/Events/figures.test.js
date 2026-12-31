import { expect, it, vi } from 'vitest';
import { renderEventPage, renderEventPageHtml } from '@/testing/renderEventPage.js';
import Cache from './Cache.vue';
import Commands from './Commands.vue';
import Exceptions from './Exceptions.vue';
import Jobs from './Jobs.vue';
import Logs from './Logs.vue';
import Mail from './Mail.vue';
import Notifications from './Notifications.vue';
import OutgoingRequests from './OutgoingRequests.vue';
import Queries from './Queries.vue';
import Requests from './Requests.vue';
import ScheduledTasks from './ScheduledTasks.vue';
import Users from './Users.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const durations = { average: 84_000, slowest: 9_400_000, p95: 312_000, p99: 1_400_000 };
const responses = { events: 1_062, previous: 1_000, client_errors: 46, server_errors: 4, ...durations };
const more = '6.2% more than the day before';

/** What each page shows beside its chart, from the top: label, value and note. */
const pages = [
    [
        'Requests', Requests, responses,
        [
            ['Requests', '1,062', more],
            ['4xx responses', '46', '4.3% of requests'],
            ['5xx responses', '4', '0.4% of requests'],
            ['Average duration', '84 ms', 'Slowest request 9.4 s'],
            ['p95 duration', '312 ms', 'p99 1.4 s'],
        ],
    ],
    [
        'Outgoing requests', OutgoingRequests, responses,
        [
            ['Outgoing requests', '1,062', more],
            ['4xx responses', '46', '4.3% of requests'],
            ['5xx responses', '4', '0.4% of requests'],
            ['Average duration', '84 ms', 'Slowest request 9.4 s'],
            ['p95 duration', '312 ms', 'p99 1.4 s'],
        ],
    ],
    [
        'Queries', Queries, { events: 1_062, previous: 1_000, total_time: 89_000_000, groups: 41, ...durations },
        [
            ['Queries', '1,062', more],
            ['Total time', '1 min', 'Across all connections'],
            ['Average duration', '84 ms', 'Slowest query 9.4 s'],
            ['p95 duration', '312 ms', 'p99 1.4 s'],
            ['Distinct queries', '41', 'Grouped by statement'],
        ],
    ],
    [
        'Cache', Cache, { events: 1_100, reads: 1_062, previous: 1_000, hits: 1_000, misses: 62, writes: 30, deletes: 8, groups: 12 },
        [
            ['Cache reads', '1,062', more],
            ['Hits', '1,000', '94.2% of reads'],
            ['Misses', '62', '5.8% of reads'],
            ['Writes', '30', 'Deletes 8'],
            ['Distinct keys', '12', 'Grouped by key'],
        ],
    ],
    [
        'Jobs', Jobs, { events: 2_062, queued: 1_062, previous: 1_000, attempts: 1_000, processed: 950, released: 30, failed: 20, ...durations },
        [
            ['Queued', '1,062', more],
            ['Processed', '950', 'of 1,000 attempts'],
            ['Released', '30', 'Put back to retry'],
            ['Failed', '20', '2.0% of attempts'],
            ['Average duration', '84 ms', 'p95 312 ms'],
        ],
    ],
    [
        'Commands', Commands, { events: 1_062, previous: 1_000, successful: 1_060, failed: 2, ...durations },
        [
            ['Command runs', '1,062', more],
            ['Successful', '1,060', '99.8% of runs'],
            ['Failed', '2', 'Exit code other than 0'],
            ['Average duration', '84 ms', 'Longest run 9.4 s'],
            ['p95 duration', '312 ms', 'p99 1.4 s'],
        ],
    ],
    [
        'Scheduled tasks', ScheduledTasks,
        { events: 1_062, previous: 1_000, timed: 1_000, processed: 1_050, skipped: 10, failed: 2, ...durations },
        [
            ['Task runs', '1,062', more],
            ['Processed', '1,050', '98.9% of runs'],
            ['Skipped', '10', 'Still running or filtered out'],
            ['Failed', '2', '0.2% of runs'],
            ['Average duration', '84 ms', 'p95 312 ms'],
        ],
    ],
    [
        'Mail', Mail, { events: 1_062, previous: 1_000, groups: 3, ...durations },
        [
            ['Mail sent', '1,062', more],
            ['Mailables', '3', 'Grouped by class'],
            ['Average send time', '84 ms', 'Slowest send 9.4 s'],
            ['p95 send time', '312 ms', 'p99 1.4 s'],
        ],
    ],
    [
        'Notifications', Notifications, { events: 1_062, previous: 1_000, groups: 3, ...durations },
        [
            ['Notifications sent', '1,062', more],
            ['Notification types', '3', 'Grouped by class and channel'],
            ['Average send time', '84 ms', 'Slowest send 9.4 s'],
            ['p95 send time', '312 ms', 'p99 1.4 s'],
        ],
    ],
    [
        'Exceptions', Exceptions,
        { events: 1_062, previous: 1_000, groups: 9, unhandled: 62, unhandled_groups: 1, handled: 1_000, users: 48 },
        [
            ['Exceptions', '1,062', more],
            ['Groups', '9'],
            ['Unhandled', '62', 'In 1 group'],
            ['Handled', '1,000', 'Reported and caught'],
            ['Users affected', '48', 'Signed-in users only'],
        ],
    ],
    [
        'Users', Users, { events: 1_062, users: 1_062, previous: 1_000, requests: 500, all_requests: 1_000 },
        [
            ['Active users', '1,062', more],
            ['Requests by users', '500', '50.0% of all requests'],
        ],
    ],
];

it.each(pages)('shows every figure of the page %s, and each note', async (_, page, summary, figures) => {
    const lines = (await renderEventPage(page, summary)).split('\n').filter((line) => line !== '');
    const shown = figures.flat();
    const start = lines.findIndex((line, index) => line === shown[0] && lines[index + 1] === shown[1]);

    expect(lines.slice(start, start + shown.length)).toEqual(shown);
});

it('shows the log lines without figures', async () => {
    expect(await renderEventPageHtml(Logs, { events: 1_062 })).toContain('Log lines by level per hour').not.toContain('<dl');
});
