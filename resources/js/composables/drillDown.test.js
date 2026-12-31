import { expect, it } from 'vitest';
import { drillDown } from './drillDown.js';

it.each([
    ['requests', { method: 'GET', route: '/orders' }, 'GET /orders', null],
    ['requests', { method: 'GET', route: '' }, 'GET without a matching route', null],
    ['queries', { query: 'select 1', connection: 'pgsql' }, 'select 1', 'pgsql'],
    ['outgoing-requests', { host: 'api.example.com' }, 'api.example.com', null],
    ['jobs', { job: 'App\\Jobs\\Charge', queue: 'payments' }, 'App\\Jobs\\Charge', 'payments queue'],
    ['jobs', { job: 'App\\Jobs\\Charge', queue: '' }, 'App\\Jobs\\Charge', null],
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
        jobs: ['time', 'outcome', 'queue', 'duration'],
    });

    for (const { columns } of Object.values(drillDown)) {
        expect(columns.filter(({ sortable }) => sortable).map(({ key }) => key)).toEqual(['time', 'duration']);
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
])('writes the result of an event of %s, %s %s, as "%s"', (type, key, value, text, tone) => {
    const column = drillDown[type].columns.find((each) => each.key === key);

    expect(column.format(value)).toBe(text);
    expect(column.tone(value)).toBe(tone);
});

it('calls a user without a name a guest, and leaves out a duration that nobody measured', () => {
    const format = (type, key, value) => drillDown[type].columns.find((column) => column.key === key).format(value);

    expect(format('requests', 'user', null)).toBe('Guest');
    expect(format('requests', 'user', 'zoe@acme.test')).toBe('zoe@acme.test');
    expect(format('jobs', 'duration', null)).toBe('–');
    expect(format('jobs', 'duration', 0)).toBe('0 µs');
});

const execution = (type, name) => ({ id: '01a2c14b-f42b-7c31-9e0b-5d2f7a4486c1', type, name });

it.each([
    [execution('request', 'GET /orders'), 'GET /orders', 'GET /orders'],
    [execution('job', 'App\\Jobs\\Charge'), 'Job Charge', 'Job App\\Jobs\\Charge'],
    [execution(null, null), 'Not recorded yet', 'What is known of it'],
])('says what ran a query or an outgoing request: %j', (ranBy, text, title) => {
    for (const type of ['queries', 'outgoing-requests']) {
        const linked = drillDown[type].columns.filter(({ leadsTo }) => leadsTo);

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
])('leads from the time of %s %j to an execution', (type, event, title) => {
    const linked = drillDown[type].columns.filter(({ leadsTo }) => leadsTo);

    expect(linked.map(({ key }) => key)).toEqual(['time']);
    expect(linked[0].leadsTo(event)).toBe(title);
});
