import { expect, it } from 'vitest';
import { agoColumn, durationColumn } from './eventColumns.js';

it('shows a duration that is not known as a dash, and not as zero', () => {
    const { format } = durationColumn('average', 'Average', 'w-23');

    expect([null, 0, 2_000_000].map(format)).toEqual(['–', '0 µs', '2 s']);
});

it('shows what never happened as a dash, and not as long ago', () => {
    const { format } = agoColumn('last_run', 'Last run', 'w-23');

    expect([null, new Date().toISOString()].map(format)).toEqual(['–', 'Just now']);
});
