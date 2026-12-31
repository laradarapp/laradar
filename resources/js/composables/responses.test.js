import { expect, it } from 'vitest';
import { responseFigures } from './responses.js';

const summary = {
    events: 1_280_000,
    previous: 1_205_273,
    client_errors: 46_084,
    server_errors: 412,
    average: 84_000,
    slowest: 9_400_000,
    p95: 312_000,
    p99: 1_400_000,
};

it('writes the figures of a period', () => {
    expect(responseFigures('Requests', summary, '24H')).toEqual([
        { label: 'Requests', value: '1.28M', note: '6.2% more than the day before' },
        { label: '4xx responses', value: '46,084', note: '3.6% of requests', tone: 'warning' },
        { label: '5xx responses', value: '412', note: '0.03% of requests', tone: 'error' },
        { label: 'Average duration', value: '84 ms', note: 'Slowest request 9.4 s' },
        { label: 'p95 duration', value: '312 ms', note: 'p99 1.4 s' },
    ]);
});

it('is coloured only when there are errors', () => {
    expect(responseFigures('Requests', { ...summary, client_errors: 0 }, '24H')[1]).toMatchObject({ value: '0', tone: undefined });
    expect(responseFigures('Requests', { ...summary, server_errors: 0 }, '24H')[2]).toMatchObject({ value: '0', note: '0% of requests', tone: undefined });
});
