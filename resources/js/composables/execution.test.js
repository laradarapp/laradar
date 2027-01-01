import { expect, it, vi } from 'vitest';
import {
    beginningOf,
    describeAttempts,
    describeLine,
    executionFigures,
    executionName,
    lineDetail,
    lineLabel,
    lineTitles,
    momentLabel,
    placeLine,
    shortExecutionName,
} from './execution.js';

it.each([
    ['request', 'GET /orders', 'GET /orders', 'GET /orders'],
    ['request', '', 'Request', 'Request'],
    ['job', 'App\\Jobs\\Charge', 'Job App\\Jobs\\Charge', 'Job Charge'],
    ['command', 'orders:export', 'Command orders:export', 'Command orders:export'],
    ['scheduled_task', 'orders:export', 'Scheduled task orders:export', 'Scheduled task orders:export'],
    ['scheduled_task', '', 'Scheduled task', 'Scheduled task'],
])('names the %s "%s"', (type, name, whole, short) => {
    expect(executionName(type, name)).toBe(whole);
    expect(shortExecutionName(type, name)).toBe(short);
});

it.each([
    ['as long as the execution', { offset: 0, duration: 100 }, 100, { left: 0, width: 100 }],
    ['within it', { offset: 25, duration: 50 }, 100, { left: 25, width: 50 }],
    ['longer than it', { offset: 25, duration: 500 }, 100, { left: 25, width: 75 }],
    ['after its end', { offset: 101, duration: 5 }, 100, { left: 100, width: null }],
    ['at its end', { offset: 100, duration: 5 }, 100, { left: 100, width: null }],
    ['of no time', { offset: 25, duration: 0 }, 100, { left: 25, width: 0 }],
    ['without a duration', { offset: 25, duration: null }, 100, { left: 25, width: null }],
    ['of an execution of no time', { offset: 0, duration: 5 }, 0, null],
    ['of an execution that nobody timed', { offset: 0, duration: 5 }, null, null],
])('places a line %s', (_, line, total, expected) => {
    expect(placeLine(line, total)).toEqual(expected);
});

it('says in words what a bar stands for, to the microsecond', () => {
    expect(describeLine({ kind: 'query', offset: 340, duration: 3_100 })).toBe('Query, after 340 µs, took 3.1 ms');
    expect(describeLine({ kind: 'cache_event', offset: 0, duration: null })).toBe('Cache, after 0 µs');
});

it.each([
    [{ type: 'request', result: '200', duration: 0 }, 'Started'],
    [{ type: 'scheduled_task', result: 'processed', duration: 5 }, 'Started'],
    [{ type: 'scheduled_task', result: 'processed', duration: null }, 'Ended'],
    [{ type: 'scheduled_task', result: 'failed', duration: null }, 'Ended'],
    [{ type: 'scheduled_task', result: 'skipped', duration: null }, 'Skipped'],
])('calls the moment of %j "%s"', (execution, label) => {
    expect(momentLabel(execution)).toBe(label);
    expect(executionFigures({ moment: 1_798_600_000_000_000, ...execution })[2].label).toBe(label);
});

it('words each attempt by its number, if it is recorded, and outcome, and says when it started', () => {
    vi.stubEnv('TZ', 'UTC');
    const moment = Date.UTC(2026, 11, 29, 14, 2, 12, 100) * 1_000 + 999;

    expect(describeAttempts({ total: 9, rows: [{ id: 'e1', outcome: 'released', attempt: 2, moment }, { id: null, outcome: 'failed', attempt: null, moment }] })).toEqual([
        { id: 'e1', text: 'Attempt 2 · Released', title: expect.stringMatching(/^Attempt that started 29 Dec 14:02:12\.100$/) },
        { id: null, text: 'Failed', title: expect.any(String) },
    ]);
    vi.unstubAllEnvs();
});

it('words the parts of a line', () => {
    expect(lineLabel({ kind: 'mail', label: '' })).toBe('Mail');
    expect(lineLabel({ kind: 'cache_event', label: '' })).toBe('');
    expect(lineDetail({ kind: 'outgoing_request', detail: '0' })).toBe('Failed');
    expect(lineDetail({ kind: 'outgoing_request', detail: '503' })).toBe('503');
    expect(lineDetail({ kind: 'cache_event', detail: 'write_failed' })).toBe('Write failed');
    expect(lineDetail({ kind: 'query', detail: 'pgsql' })).toBe('pgsql');
});

it('has the beginning of what a line opens', () => {
    expect(beginningOf({ kind: 'log', label: 'No total', detail: 'error', is_label_cut: false })).toEqual({ level: 'error', message: 'No total' });
    expect(beginningOf({ kind: 'log', label: 'No', detail: 'error', is_label_cut: true }).message).toBe('No…');
    expect(beginningOf({ kind: 'exception', label: 'E', detail: 'Unhandled: Handled: odd', is_detail_cut: false })).toEqual({ message: 'Handled: odd' });
    expect(beginningOf({ kind: 'exception', label: 'E', detail: 'Handled: No', is_detail_cut: true }).message).toBe('No…');
});

it('says in a tooltip when the text goes on, and where', () => {
    const query = { kind: 'query', label: 'select 1', detail: 'pgsql', open: null, is_label_cut: false, is_detail_cut: false };
    expect(lineTitles(query)).toEqual({ label: 'select 1', detail: 'pgsql' });
    expect(lineTitles({ ...query, is_label_cut: true })).toEqual({
        label: 'select 1… (cut here: follow the link to see all of it)',
        detail: 'pgsql',
    });
    expect(lineTitles({ ...query, kind: 'exception', label: 'E', detail: 'Handled: Odd', open: 'b2.1', is_detail_cut: true })).toEqual({
        label: 'E',
        detail: 'Handled: Odd… (cut here: open this line to see all of it)',
    });
});
