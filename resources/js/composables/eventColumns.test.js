import { expect, it } from 'vitest';
import { durationColumn } from './eventColumns.js';

it('shows a duration that is not known as a dash, and not as zero', () => {
    const { format } = durationColumn('average', 'Average', 'w-23');

    expect([null, 0, 2_000_000].map(format)).toEqual(['–', '0 µs', '2 s']);
});
