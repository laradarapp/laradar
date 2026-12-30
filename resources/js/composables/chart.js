import { formatCount } from './formatCount.js';
import { formatBucket } from './formatTime.js';

/** How many bars share a label, by the number of bars: hours by three, half days by two days, and so on. */
const BARS_PER_LABEL = { 60: 10, 24: 3, 28: 4, 30: 5, 90: 15 };

/**
 * The labels below a chart, each at the left edge of its bar.
 *
 * @param {number[]} starts of the bars, in seconds
 * @param {number} width of a bar, in seconds
 * @returns {{left: number, text: string}[]} the position in percent
 */
export function chartLabels(starts, width) {
    const step = BARS_PER_LABEL[starts.length] ?? starts.length;

    return starts
        .map((start, index) => ({ left: (index / starts.length) * 100, text: formatBucket(new Date(start * 1_000), width) }))
        .filter((label, index) => index % step === 0);
}

/**
 * Says in words what a chart shows, for those who cannot see it.
 */
export function describeChart(title, series, numbers) {
    const totals = series.map(({ key, label }) => `${label} ${formatCount(numbers[key].reduce((sum, number) => sum + number, 0))}`);

    return `${title}. ${totals.join(', ')}.`;
}
