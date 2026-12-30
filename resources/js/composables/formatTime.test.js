import { afterEach, describe, expect, it, vi } from 'vitest';
import { formatAgo, formatBucket, formatClock, formatDate, formatExactTime, formatMoment, formatUntil } from './formatTime.js';

const time = new Date('2026-12-29T20:45:11.482Z');

afterEach(() => vi.unstubAllEnvs());

describe.each([
    ['UTC', '20:45', '29 Dec', '29 December 2026'],
    // Half an hour off, and already the next day.
    ['Asia/Kolkata', '02:15', '30 Dec', '30 December 2026'],
    ['America/St_Johns', '17:15', '29 Dec', '29 December 2026'],
])('in the time zone %s', (zone, clock, date, fullDate) => {
    it('shows local times and dates', () => {
        vi.stubEnv('TZ', zone);

        expect(formatClock(time)).toBe(clock);
        expect(formatDate(time)).toBe(fullDate);
        expect(formatExactTime(time, time)).toBe(`${clock}:11.482`);
        expect(formatExactTime(time, new Date('2027-01-05T12:00:00Z'))).toBe(`${date} ${clock}:11.482`);
        expect(formatBucket(time, 60)).toBe(clock);
        expect(formatBucket(time, 3_600)).toBe(clock);
        expect(formatBucket(time, 21_600)).toBe(date);
        expect(formatBucket(time, 86_400)).toBe(date);
    });
});

it('labels a day of the server with the local date on which it starts', () => {
    // Days start at midnight UTC, which west of it is still the evening before.
    const start = new Date('2026-12-29T00:00:00Z');

    for (const [zone, date] of [
        ['America/New_York', '28 Dec'],
        ['Pacific/Honolulu', '28 Dec'],
        ['UTC', '29 Dec'],
        ['Asia/Kolkata', '29 Dec'],
    ]) {
        vi.stubEnv('TZ', zone);
        expect(formatBucket(start, 86_400), zone).toBe(date);
    }
});

it('writes midnight as 00:00', () => {
    vi.stubEnv('TZ', 'UTC');

    expect(formatClock(new Date('2026-12-29T00:00:00Z'))).toBe('00:00');
});

it.each([
    [-5, 'Just now'], // The clocks of two hosts differ.
    [59, 'Just now'],
    [60, '1 min ago'],
    [3_599, '59 min ago'],
    [3_600, '1 hr ago'],
    [86_399, '23 hr ago'],
    [86_400, '1 day ago'],
    [259_200, '3 days ago'],
])('formats %i seconds ago as %s', (seconds, expected) => {
    expect(formatAgo(new Date(time.getTime() - seconds * 1_000), time)).toBe(expected);
});

it.each([
    [-5, 'In 0 min'],
    [3_599, 'In 59 min'],
    [3_600, 'In 1 hr'],
    [86_399, 'In 23 hr'],
    [86_400, 'In 1 day'],
    [604_799, 'In 6 days'],
])('formats %i seconds from now as %s', (seconds, expected) => {
    expect(formatUntil(new Date(time.getTime() + seconds * 1_000), time)).toBe(expected);
});

it('formats a moment in words', () => {
    vi.stubEnv('TZ', 'UTC');

    expect(formatMoment(new Date('2026-12-26T09:14:59Z'))).toBe('26 December at 09:14');
});
