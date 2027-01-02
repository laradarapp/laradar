import { expect, it } from 'vitest';
import { describeFinding } from './alerts.js';

const hour = '2027-01-02T14:00:00Z';
const describe = (trigger, data, told = 'sent') => describeFinding({ id: 1, trigger, hour, data, told }, 'abc');

it.each([
    [
        'new_exception',
        { label: 'App\\Exceptions\\CardDeclined', place: 'app/Pay.php:88', count: 1, group: 'aa' },
        ['App\\Exceptions\\CardDeclined', 'app/Pay.php:88', '1 time', 'exceptions/aa'],
    ],
    [
        'new_exception',
        {
            number: 1234,
            top: ['A\\One', 'Two', 'Three', 'Four'].map((label) => ({ label, place: 'x:1', count: 2000 })),
        },
        ['1,234 new exceptions', 'One (2,000), Two (2,000), Three (2,000) and more', '1,234', 'exceptions'],
    ],
    ['failed_jobs', { count: 12, top: [{ label: 'App\\Jobs\\Import', count: 12 }] }, ['12 failed jobs', 'Import (12)', '12', 'jobs']],
    ['failed_task', { label: 'prune', place: '0 * * * *', count: 3, group: 'bb' }, ['prune', '0 * * * *', '3 times', 'scheduled-tasks/bb']],
    ['failed_task', { number: 21, top: [{ label: 'a', place: '', count: 1 }] }, ['21 failed tasks', 'a (1) and more', '21', 'scheduled-tasks']],
    [
        'server_errors',
        { count: 11, requests: 2000, share: 5.5 },
        ['5.5% of requests answered with an error of the server', '11 of 2,000 requests', '5.5%', 'requests'],
    ],
])('describes %s and leads to its events: %j', (trigger, data, [what, place, figure, path]) => {
    expect(describe(trigger, data)).toMatchObject({ what, place, figure, href: `/environments/abc/${path}` });
});

it('describes a silence by its last event', () => {
    const row = describe('no_events', { hours: 24, last_event_at: '2027-01-01T14:10:00Z' });

    expect(row).toMatchObject({ what: 'No events for 24 hours', figure: '24 hours', href: '/environments/abc/overview' });
    expect(row.place).toMatch(/^The last one arrived on \d+ January at \d\d:10$/);
});

it.each([
    ['sent', 'Sent', 'ok'],
    ['waiting', 'Waiting', null],
    ['failed', 'Not delivered', 'warning'],
])('says whether somebody was told: %s', (told, text, tone) => {
    expect(describe('failed_jobs', { count: 1, top: [] }, told).told).toEqual({ text, tone });
});

it('says nothing when nobody had asked', () => {
    expect(describe('failed_jobs', { count: 1, top: [] }, null).told).toBe(null);
});
