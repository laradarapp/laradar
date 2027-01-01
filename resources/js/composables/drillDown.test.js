import { expect, it } from 'vitest';
import { drillDown, eventHref, workTables } from './drillDown.js';

it.each([
    ['requests', { method: 'GET', route: '/orders' }, 'GET /orders', null],
    ['requests', { method: 'GET', route: '' }, 'GET without a matching route', null],
    ['queries', { query: 'select 1', connection: 'pgsql' }, 'select 1', 'pgsql'],
    ['outgoing-requests', { host: 'api.example.com' }, 'api.example.com', null],
    ['jobs', { job: 'App\\Jobs\\Charge', queue: 'payments' }, 'App\\Jobs\\Charge', 'payments queue'],
    ['jobs', { job: 'App\\Jobs\\Charge', queue: '' }, 'App\\Jobs\\Charge', null],
    ['exceptions', { exception: 'RuntimeException', location: 'app/Cart.php:88' }, 'RuntimeException', null],
    ['commands', { command: 'orders:export' }, 'orders:export', null],
    ['scheduled-tasks', { task: 'orders:export', schedule: '0 3 * * *' }, 'orders:export', '0 3 * * *'],
    ['mail', { mailable: 'App\\Mail\\Receipt' }, 'App\\Mail\\Receipt', null],
    ['mail', { mailable: '' }, 'Mail without a mailable', null],
    ['notifications', { notification: 'App\\Notifications\\Paid', channel: 'slack' }, 'App\\Notifications\\Paid', 'slack channel'],
    ['notifications', { notification: 'App\\Notifications\\Paid', channel: '' }, 'App\\Notifications\\Paid', null],
    ['cache', { key: 'cart:1' }, 'cart:1', null],
    ['users', { name: 'Zoë', username: 'zoe@acme.test' }, 'Zoë', 'zoe@acme.test'],
    ['users', { name: '1207', username: '' }, '1207', null],
])('names a group of %s by %j', (type, group, name, addition) => {
    expect(drillDown[type].nameOf(group)).toBe(name);
    expect(drillDown[type].additionOf(group)).toBe(addition);
});

it('lists what is known of each event', () => {
    const columns = Object.fromEntries(Object.entries(drillDown).map(([type, { columns }]) => [type, columns.map(({ key }) => key)]));

    expect(columns).toEqual({
        requests: ['time', 'status', 'user', 'duration'],
        queries: ['time', 'connection', 'execution', 'duration'],
        'outgoing-requests': ['time', 'status', 'execution', 'duration'],
        jobs: ['time', 'outcome', 'attempt', 'queue', 'duration'],
        exceptions: ['time', 'message', 'handled', 'user', 'execution'],
        commands: ['time', 'outcome', 'duration'],
        'scheduled-tasks': ['time', 'outcome', 'duration'],
        mail: ['time', 'execution', 'duration'],
        notifications: ['time', 'execution', 'duration'],
        cache: ['time', 'event', 'execution'],
        users: ['time', 'outcome', 'label', 'duration'],
    });

    const sortedBy = { exceptions: ['time'], cache: ['time'], users: [] };
    for (const [type, { columns }] of Object.entries(drillDown)) {
        const sorts = sortedBy[type] ?? ['time', 'duration'];
        expect(columns.filter(({ sortable }) => sortable).map(({ key }) => key)).toEqual(sorts);
    }
});

it.each([
    ['requests', 'status', 200, '200', 'ok'],
    ['requests', 'status', 302, '302', 'ok'],
    ['requests', 'status', 422, '422', 'warning'],
    ['requests', 'status', 500, '500', 'error'],
    ['outgoing-requests', 'status', 0, 'Failed', 'error'],
    ['jobs', 'outcome', 'queued', 'Queued', null],
    ['jobs', 'outcome', 'processed', 'Processed', 'ok'],
    ['jobs', 'outcome', 'released', 'Released', 'warning'],
    ['jobs', 'outcome', 'failed', 'Failed', 'error'],
    ['exceptions', 'handled', 0, 'Unhandled', 'error'],
    ['exceptions', 'handled', 1, 'Handled', null],
    ['commands', 'outcome', 'successful', 'Successful', 'ok'],
    ['commands', 'outcome', 'failed', 'Failed', 'error'],
    ['scheduled-tasks', 'outcome', 'processed', 'Processed', 'ok'],
    ['scheduled-tasks', 'outcome', 'processed_untimed', 'Processed in the background', 'ok'],
    ['scheduled-tasks', 'outcome', 'skipped', 'Skipped', 'warning'],
    ['scheduled-tasks', 'outcome', 'failed', 'Failed', 'error'],
    ['scheduled-tasks', 'outcome', 'failed_untimed', 'Failed in the background', 'error'],
    ['cache', 'event', 'hit', 'Hit', 'ok'],
    ['cache', 'event', 'miss', 'Miss', 'warning'],
    ['cache', 'event', 'write', 'Write', null],
    ['cache', 'event', 'delete', 'Delete', null],
    ['cache', 'event', 'write_failed', 'Write failed', 'error'],
    ['cache', 'event', 'delete_failed', 'Delete failed', 'error'],
    ['users', 'outcome', 200, '200', 'ok'],
    ['users', 'outcome', 404, '404', 'warning'],
    ['users', 'outcome', 500, '500', 'error'],
    ['users', 'outcome', 'handled', 'Handled', null],
    ['users', 'outcome', 'unhandled', 'Unhandled', 'error'],
])('writes the result of an event of %s, %s %s, as "%s"', (type, key, value, text, tone) => {
    const column = drillDown[type].columns.find((each) => each.key === key);

    expect(column.format(value)).toBe(text);
    expect(column.tone(value)).toBe(tone);
});

it('calls a user without a name a guest, and leaves out a duration that nobody measured', () => {
    const format = (type, key, value) => drillDown[type].columns.find((column) => column.key === key).format(value);

    expect(format('requests', 'user', null)).toBe('Guest');
    expect(format('requests', 'user', 'zoe@acme.test')).toBe('zoe@acme.test');
    // An exception in a job has no visitor at all.
    expect(format('exceptions', 'user', null)).toBe('–');
    expect(format('exceptions', 'user', 'zoe@acme.test')).toBe('zoe@acme.test');
    expect(format('jobs', 'duration', null)).toBe('–');
    expect(format('scheduled-tasks', 'duration', null)).toBe('–');
    expect(format('jobs', 'duration', 0)).toBe('0 µs');
});

const execution = (type, name) => ({ id: '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1', type, name });

it.each([
    [execution('request', 'GET /orders'), 'GET /orders', 'GET /orders'],
    [execution('job', 'App\\Jobs\\Charge'), 'Job Charge', 'Job App\\Jobs\\Charge'],
    [execution(null, null), 'Not recorded yet', 'What is known of it'],
])('says what ran an event that is no execution itself: %j', (ranBy, text, title) => {
    for (const type of ['queries', 'outgoing-requests', 'exceptions', 'mail', 'notifications', 'cache']) {
        const linked = drillDown[type].columns.filter(({ leadsTo, path }) => leadsTo && !path);

        expect(linked.map(({ label }) => label)).toEqual(['Ran by']);
        expect(linked[0].format(ranBy)).toBe(text);
        expect(linked[0].leadsTo({ execution: ranBy })).toBe(title);
        expect(linked[0].format(null)).toBe('–');
    }
});

it.each([
    ['requests', {}, 'What happened during this request'],
    ['jobs', { outcome: 'queued' }, 'What queued this job'],
    ['jobs', { outcome: 'failed' }, 'What happened during this attempt'],
    ['commands', { outcome: 'failed' }, 'What happened during this run'],
    ['scheduled-tasks', { outcome: 'processed' }, 'What happened during this run'],
    // Stamped with its end.
    ['scheduled-tasks', { outcome: 'processed_untimed' }, 'What happened during this run, which ended then'],
    ['users', { outcome: 200 }, 'What happened during this request'],
    ['users', { outcome: 'handled' }, 'What happened around this exception'],
])('leads from the time of %s %j to an execution', (type, event, title) => {
    const linked = drillDown[type].columns.filter(({ leadsTo, path }) => leadsTo && !path);

    expect(linked.map(({ key }) => key)).toEqual(['time']);
    expect(linked[0].leadsTo(event)).toBe(title);
});

const summary = {
    events: 3, reads: 3, previous: 0, attempts: 3, timed: 3, processed: 1, skipped: 1, failed: 1, successful: 2, released: 0, queued: 0,
    hits: 1, misses: 1, writes: 1, deletes: 0, handled: 1, unhandled: 2, unhandled_groups: 1, users: 1, groups: 1, total_time: 3,
    success: 1, client_errors: 1, server_errors: 1, average: 1, slowest: 1, p95: 1, p99: 1,
};

it('leaves out of one group what only several have', () => {
    const labels = (type, isOne) => drillDown[type].figures(summary, '24H', isOne).map(({ label }) => label);
    const missing = Object.keys(drillDown).map((type) => [type, labels(type, false).filter((label) => !labels(type, true).includes(label))]);

    expect(Object.fromEntries(missing.filter(([, labels]) => labels.length > 0))).toEqual({
        queries: ['Distinct queries'],
        exceptions: ['Groups'],
        mail: ['Mailables'],
        notifications: ['Notification types'],
        cache: ['Distinct keys'],
    });
});

it('lists the requests and the exceptions of a user apart, in one order', () => {
    const { requests, exceptions } = drillDown.users.lists;

    expect(requests.columns.map(({ label }) => label)).toEqual(['Time', 'Status', 'Request', 'Duration']);
    expect(exceptions.columns.map(({ label }) => label)).toEqual(['Time', 'Exception', 'Message', 'State']);
    expect([...requests.columns, ...exceptions.columns].filter(({ sortable }) => sortable)).toEqual([]);
});

it('leads from the user of a request or an exception to their page, and from a guest nowhere', () => {
    const leading = Object.entries(drillDown).filter(([, { columns }]) => columns.some(({ path }) => path));
    expect(leading.map(([type]) => type)).toEqual(['requests', 'exceptions']);

    for (const [, { columns }] of leading) {
        const column = columns.find(({ path }) => path);

        expect(column.key).toBe('user');
        expect(column.leadsTo({ user: 'zoe@acme.test' })).toBe('zoe@acme.test');
        expect(eventHref(column, { user_group: 'u1', execution: { id: 'e1' } }, 'abc', '7D')).toBe('/environments/abc/users/u1?period=7D');
        expect(eventHref(column, { user_group: null, execution: { id: 'e1' } }, 'abc', '7D')).toBeNull();
    }
});

it('leads from any other column to the execution of the event, if its id leads somewhere', () => {
    const [time] = drillDown.requests.columns;

    expect(eventHref(time, { user_group: 'u1', execution: { id: 'e1' } }, 'abc', '7D')).toBe('/environments/abc/executions/e1?period=7D');
    expect(eventHref(time, { user_group: 'u1', execution: null }, 'abc', '7D')).toBeNull();
});

it('has one column that takes the rest in every table of events, callers and work', () => {
    const tables = Object.entries(drillDown).flatMap(([type, definition]) =>
        // An open row lists the events of a user, and their page has two lists instead.
        type === 'users' ? Object.values(definition.lists) : [definition, ...workTables(definition)],
    );

    expect(tables.map(({ columns }) => columns.filter(({ takesRest }) => takesRest).length)).toEqual(tables.map(() => 1));
});

it('says in a tooltip when a statement or host goes on', () => {
    for (const table of workTables(drillDown.requests)) {
        const row = { group: 'a', label: 'select 1', is_label_cut: false };
        expect(table.rowOf(row)).toMatchObject({ name: 'select 1', title: 'select 1' });
        expect(table.rowOf({ ...row, is_label_cut: true }).title).toBe('select 1… (cut here: follow the link to see all of it)');
    }
});
