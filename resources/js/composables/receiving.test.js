import { expect, it } from 'vitest';
import { describeReceiving } from './receiving.js';

const now = new Date('2026-12-30T12:00:00Z');

it.each([
    ['2026-12-30T12:00:00Z', 'receiving', 'Just now'],
    // The clock of the browser is behind.
    ['2026-12-30T12:05:00Z', 'receiving', 'Just now'],
    ['2026-12-29T12:01:00Z', 'receiving', '23 hr ago'],
    ['2026-12-29T12:00:00Z', 'quiet', 'No events for 1 day'],
    ['2026-12-27T11:00:00Z', 'quiet', 'No events for 3 days'],
    [null, 'never', 'No events received'],
])('describes a last event at %s as %s', (lastEventAt, state, text) => {
    expect(describeReceiving(lastEventAt, now)).toEqual({ state, text });
});
