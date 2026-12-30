import { formatPercent } from './formatPercent.js';
import { periods } from './periods.js';

/**
 * Compares a number with that of the period before, such as "6.2% more than the day before".
 *
 * @param {number|null} previous null when events are not kept long enough to compare
 * @param {string} period such as "24H"
 * @returns {string|null} null when there is no comparison
 */
export function comparePeriods(current, previous, period) {
    // Nothing has a share of zero.
    if (previous === null || previous === 0) {
        return null;
    }

    if (current === previous) {
        return `The same as ${periods[period].before}`;
    }

    const change = formatPercent(Math.abs(current - previous) / previous);

    return `${change} ${current > previous ? 'more' : 'fewer'} than ${periods[period].before}`;
}

/**
 * Formats the change of a number since a comparable time, such as "+6.3%". It is "–" when there is nothing to compare with.
 */
export function formatChange(current, previous) {
    if (previous === 0) {
        return '–';
    }

    const sign = current === previous ? '' : current > previous ? '+' : '-';

    return `${sign}${formatPercent(Math.abs(current - previous) / previous)}`;
}
