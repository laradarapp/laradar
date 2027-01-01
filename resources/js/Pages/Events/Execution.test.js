import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Execution from './Execution.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({ url: '/', props: { environment: { uuid: 'abc' } } }),
}));

beforeEach(() => vi.stubEnv('TZ', 'UTC'));
afterEach(() => vi.unstubAllEnvs());

const own = {
    id: '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1',
    type: 'request',
    name: 'POST /checkout',
    group: 'a1',
    result: '500',
    moment: Date.UTC(2026, 11, 29, 14, 2, 11, 482) * 1_000 + 123,
    duration: 100_000,
    user: 'zoe@acme.test',
    user_group: 'u1',
    queue: '',
    job_id: '',
    attempt: null,
    expression: '',
    server: 'web-1',
};
const line = (changes) => ({ offset: 340, kind: 'query', label: 'select 1', detail: 'pgsql', duration: 3_100, group: 'b2', ...changes });

async function render(execution, rows = [line()], total = rows?.length) {
    const html = await renderToString(
        createSSRApp({ render: () => h(Execution, { period: '7D', query: { open: null }, execution, timeline: rows && { rows, total } }) }),
    );

    return html.replace(/<!--.*?-->/g, '');
}

const textOf = (html) => html.replace(/<[^>]*>/g, '\n').replace(/\s*\n\s*/g, '\n');
const bars = (html) => [...html.matchAll(/style="(left:[^"]*)"/g)].map(([, style]) => style);
const back = (html) => html.match(/<header.*?<a href="([^"]*)" aria-label="([^"]*)"/s)?.slice(1);

it.each([
    ['a request', {}, 'Status\n500\nDuration\n100 ms\nStarted\n14:02:11.482\n29 December 2026\nUser\nzoe@acme.test\nServer\nweb-1\n', 'requests/a1', 'All requests to this route'],
    ['a request of a guest', { user: null, user_group: null, server: null }, 'User\nGuest\nServer\n–\nNot recorded\n', 'requests/a1', 'All requests to this route'],
    [
        'a job',
        { type: 'job', name: 'App\\Jobs\\Charge', result: 'released', queue: 'payments', job_id: 'j-1', attempt: 2, queued_by: null },
        'Outcome\nReleased\nDuration\n100 ms\nStarted\n14:02:11.482\n29 December 2026\nAttempt\n2\nQueue\npayments\nJob j-1\nQueued by\n–\nNot recorded\nServer\nweb-1\n',
        'jobs/a1',
        'All events of this job',
    ],
    ['a command', { type: 'command', name: 'orders:export', result: 'successful' }, 'Outcome\nSuccessful\nDuration\n100 ms\nStarted\n', 'commands/a1', 'All runs of this command'],
    [
        'a scheduled task',
        { type: 'scheduled_task', name: 'orders:export', result: 'processed', expression: '0 3 * * *' },
        'Started\n14:02:11.482\n29 December 2026\nSchedule\n0 3 * * *\nServer\nweb-1\n',
        'scheduled-tasks/a1',
        'All runs of this task',
    ],
])('shows what %s was, and leads back in the same period', async (_, changes, figures, path, label) => {
    const html = await render({ ...own, trace_id: 'the-trace', ...changes });

    expect(html).toMatch(new RegExp(`<h1[^>]*>${RegExp.escape({ ...own, ...changes }.name)}<`));
    expect(textOf(html)).toContain(figures);
    expect(back(html)).toEqual([`/environments/abc/${path}?period=7D`, label]);
    expect(html).not.toContain('the-trace');
});

it('gives each figure the room of its text, and lets only the id of a job give way to the others', async () => {
    const strip = (await render({ ...own, type: 'job', name: 'App\\Jobs\\Charge', queue: 'payments', job_id: 'j-1', attempt: 2, queued_by: null })).match(
        /<dl.*?<\/dl>/s,
    )[0];
    const givingWay = [...strip.matchAll(/<dd class="[^"]*contain-inline-size[^"]*" title="([^"]*)"/g)].map(([, title]) => title);

    expect(strip).toMatch(/^<dl class="[^"]*auto-cols-\[minmax\(0,auto\)\]/);
    expect(strip).toMatch(/title="payments"[^>]*>payments</);
    expect(givingWay).toEqual(['Job j-1']);
});

it('leads to the user of a request, in the same period', async () => {
    expect(await render(own)).toMatch(/<a href="\/environments\/abc\/users\/u1\?period=7D"[^>]*>zoe@acme\.test<\/a>/);
    expect(await render({ ...own, user: null, user_group: null })).not.toContain('/users/');
});

it('shows each kind of event, with a link to its group if it has one', async () => {
    const html = await render(own, [
        line({}),
        line({ kind: 'outgoing_request', label: 'api.example.com', detail: '0' }),
        line({ kind: 'queued_job', label: 'App\\Jobs\\Charge', detail: 'payments', duration: null }),
        line({ kind: 'cache_event', label: 'cart:1', detail: 'hit', duration: null }),
        line({ kind: 'log', label: 'Low stock', detail: 'warning', duration: null, group: null }),
        line({ kind: 'exception', label: 'RuntimeException', detail: 'Unhandled: No stock', duration: null }),
        line({ kind: 'mail', label: '', detail: '' }),
        line({ kind: 'notification', label: 'App\\Notifications\\Paid', detail: 'slack' }),
    ]);
    const table = html.slice(html.indexOf('<tbody'));

    expect(textOf(table)).toBe(
        [
            '', '340 µs', 'Query', 'select 1', 'pgsql', '3.1 ms',
            '340 µs', 'Outgoing request', 'api.example.com', 'Failed', '3.1 ms',
            '340 µs', 'Queued job', 'App\\Jobs\\Charge', 'payments', '–',
            '340 µs', 'Cache', 'cart:1', 'Hit', '–',
            '340 µs', 'Log', 'Low stock', 'Warning', '–',
            '340 µs', 'Exception', 'RuntimeException', 'Unhandled: No stock', '–',
            '340 µs', 'Mail', 'Mail', '3.1 ms',
            '340 µs', 'Notification', 'App\\Notifications\\Paid', 'slack', '3.1 ms', '',
        ].join('\n'),
    );
    expect([...table.matchAll(/href="([^"]*)"/g)].map(([, href]) => href)).toEqual([
        '/environments/abc/queries/b2?period=7D',
        '/environments/abc/outgoing-requests/b2?period=7D',
        '/environments/abc/jobs/b2?period=7D',
        '/environments/abc/cache/b2?period=7D',
        '/environments/abc/exceptions/b2?period=7D',
        '/environments/abc/mail/b2?period=7D',
        '/environments/abc/notifications/b2?period=7D',
    ]);
});

it('links the attempts of a queued job, the latest first', async () => {
    const attempt = (id, outcome, second, number = null) => ({ id, outcome, attempt: number, moment: Date.UTC(2026, 11, 29, 14, 2, second, 100) * 1_000 + 7 });
    const job = (attempts) => line({ kind: 'queued_job', label: 'Charge', detail: '', duration: null, attempts });
    const html = await render(own, [
        job({ total: 1_202, rows: [attempt('e3', 'failed', 14, 1_202), attempt(null, 'released', 12)] }),
        job({ total: 0, rows: [] }),
        job(null),
    ]);
    const table = html.slice(html.indexOf('<tbody'));

    expect(textOf(table)).toBe(
        [
            '', '340 µs', 'Queued job', 'Charge', 'Attempts:', 'Attempt 1202 · Failed', 'Released', 'and 1,200 more', '–',
            '340 µs', 'Queued job', 'Charge', 'No attempt recorded yet', '–',
            '340 µs', 'Queued job', 'Charge', '–', '',
        ].join('\n'),
    );
    expect([...table.matchAll(/href="([^"]*executions[^"]*)"/g)].map(([, href]) => href)).toEqual([
        '/environments/abc/executions/e3?period=7D',
    ]);
    expect(table)
        .toMatch(/title="Attempt that started 29 Dec,? 14:02:14\.100"/)
        .toContain('title="Looked for in the 30 days after it was queued"');
});

it.each([
    ['a job', { id: 'e9', type: 'job', name: 'App\\Jobs\\Import' }, 'Job Import', 'Job App\\Jobs\\Import'],
    ['something that has no record of its own yet', { id: 'e9', type: null, name: null }, 'Not recorded yet', 'What is known of it'],
])('leads from an attempt to %s that queued it', async (_, queuedBy, text, title) => {
    const html = await render({ ...own, type: 'job', name: 'App\\Jobs\\Charge', result: 'processed', queued_by: queuedBy });

    expect(html).toMatch(new RegExp(`title="${RegExp.escape(title)}"[^>]*><a href="/environments/abc/executions/e9\\?period=7D"[^>]*>${text}</a>`));
});

it('says of an attempt from an older beacon that its number is not recorded', async () => {
    const html = await render({ ...own, type: 'job', name: 'App\\Jobs\\Charge', result: 'processed', queued_by: null });

    expect(textOf(html)).toContain('Attempt\n–\nNot recorded\n');
    expect(textOf(await render(own))).not.toContain('Attempt\n');
});

it('says what queued it for a job only', async () => {
    expect(await render(own)).not.toContain('Queued by');
});

it('draws each event in proportion to the execution, with the same in words', async () => {
    const html = await render(own, [
        line({ offset: 25_000, duration: 50_000 }),
        line({ offset: 25_000, duration: null, kind: 'log' }),
        line({ offset: 150_000, duration: 10 }),
    ]);

    expect(bars(html)).toEqual([
        'left:min(25%, calc(100% - 2px));width:50%;',
        'left:min(25%, calc(100% - 6px));',
        'left:min(100%, calc(100% - 6px));',
    ]);
    expect(html).toContain('title="Query, after 25 ms, took 50 ms"').toContain('title="Log, after 25 ms"');
});

it.each([
    ['processed', 'Ended', 'Ran in the background'],
    ['skipped', 'Skipped', 'It did not run'],
])('never says that a task without a duration started, when it was %s', async (result, label, note) => {
    const html = await render({ ...own, type: 'scheduled_task', name: 'orders:export', result, duration: null });

    expect(textOf(html)).toContain(`Duration\n–\n${note}\n${label}\n14:02:11.482`).not.toContain('Started');
    expect(bars(html)).toEqual([]);
    expect(html).not.toContain('>When<');
});

it('says how many events there are', async () => {
    expect(await render(own)).toContain('>1 event<');
    expect(await render(own, [line(), line()], 12_431)).toContain('The first 2 of 12,431');
});

const unknown = { id: own.id, type: null, name: null, group: null, result: null, moment: null, duration: null, user: null };

it.each([
    ['nothing has arrived', undefined, undefined, 'flex-1" role="status"'],
    ['ClickHouse is unavailable', null, null, 'This execution is unavailable'],
    ['its own record is missing', unknown, [line()], 'The record of the execution itself is not here (yet).'],
    ['nothing else was recorded', own, [], 'Nothing else was recorded during this request.'],
    ['nothing is stored', unknown, [], 'Nothing is stored for this execution.'],
])('shows one state when %s', async (_, execution, rows, expected) => {
    const html = await render(execution, rows);
    const states = [
        'flex-1" role="status"',
        'This execution is unavailable',
        'The record of the execution itself is not here (yet).',
        'Nothing else was recorded during this request.',
        'Nothing is stored for this execution.',
    ];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
    expect(html).toContain(execution === own ? 'POST /checkout' : '>Execution<');
});
