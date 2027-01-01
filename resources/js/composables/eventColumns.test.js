import { expect, it } from 'vitest';
import { agoColumn, countColumn, durationColumn, gridOf } from './eventColumns.js';

it('shows a duration that is not known as a dash, and not as zero', () => {
    const { format } = durationColumn('average', 'Average');

    expect([null, 0, 2_000_000].map(format)).toEqual(['–', '0 µs', '2 s']);
});

it('shows what never happened as a dash, and not as long ago', () => {
    const { format } = agoColumn('last_run', 'Last run');

    expect([null, new Date().toISOString()].map(format)).toEqual(['–', 'Just now']);
});

it('gives the column that names a row the rest, and cuts others before it, but no number', () => {
    const columns = [{ key: 'job', takesRest: true }, { key: 'queue', canBeLong: true }, countColumn('total', 'Total'), { key: 'bar', width: '28%' }];

    expect(gridOf(columns, true).gridTemplateColumns).toBe('minmax(28%, auto) minmax(64px, max-content) max-content 28% max-content');
    expect(gridOf(columns, false).gridTemplateColumns).toBe('minmax(28%, auto) minmax(64px, max-content) max-content 28%');
});

it('leaves room for each long text before the columns move apart', () => {
    const gapOf = (...columns) => gridOf([{ takesRest: true, canBeLong: true }, ...columns], false).columnGap;

    expect(gapOf({})).toBe('clamp(12px, (100% - 430px) / 2 - 62px, 44px)');
    expect(gapOf({ canBeLong: true }, { canBeLong: true })).toBe('clamp(12px, (100% - 830px) / 3 - 62px, 44px)');
});

it('has no grid when no column takes the rest', () => {
    expect(gridOf([{ key: 'name' }, { key: 'role', canBeLong: true }], true)).toBeNull();
});

// Group and User take their columns from drillDown.js. Overview has no table.
const pages = Object.entries(import.meta.glob(['../Pages/Events/*.vue', '!**/{Group,User,Overview}.vue'], { query: '?raw', import: 'default', eager: true }));

it.each(pages)('has one column that takes the rest in the table of %s', (_, source) => {
    expect(source.match(/takesRest: true/g)).toHaveLength(1);
});
