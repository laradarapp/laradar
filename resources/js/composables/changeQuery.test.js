import { expect, it } from 'vitest';
import { changeQuery } from './changeQuery.js';

it('changes only the parameters it is given', () => {
    expect(changeQuery('/requests?period=7D&search=a%26b&page=3', { period: '1H', page: null })).toBe(
        '/requests?period=1H&search=a%26b',
    );
    expect(changeQuery('/requests', { search: 'é&?', page: 2 })).toBe('/requests?search=%C3%A9%26%3F&page=2');
});

it('leaves no empty query string', () => {
    expect(changeQuery('/requests?search=a', { search: '' })).toBe('/requests');
});
