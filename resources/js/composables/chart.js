import { formatCount } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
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

const LEAST_PIXELS = 2;

/**
 * How long to draw each part of the stacked bars, in the unit of the numbers. One error among thousands of requests must
 * stay visible, so no part is shorter than two pixels. The largest part of a bar gets twice that, or a quiet hour with
 * one error beside a busy hour would look like nothing but errors. ECharts has a minimum of its own, but lets such parts
 * cover each other.
 *
 * @param {number[][]} series the numbers of each part, one for each bar
 * @param {number} height of the longest bar, in pixels
 * @returns {(number|null)[][]} null draws nothing
 */
export function barLengths(series, height) {
    const bars = (series[0] ?? []).map((_, bar) => series.map((numbers) => numbers[bar]));
    const longest = Math.max(0, ...bars.map((parts) => parts.reduce((sum, number) => sum + number, 0)));
    const least = (longest * LEAST_PIXELS) / height;

    return series.map((numbers) =>
        numbers.map((number, bar) => {
            if (number === 0) {
                return null;
            }

            return Math.max(number, number === Math.max(...bars[bar]) ? least * 2 : least);
        }),
    );
}

/**
 * The points of a line of durations. A bar without requests has a duration of 0, which nothing real takes, and gets no
 * point: the line would fall to the bottom there, as if everything had been fast.
 *
 * @param {number[]} durations one for each bar, in microseconds
 * @returns {({value: number, symbol: string}|null)[]} a point without neighbours has a symbol, because there is no line to
 *     show it
 */
export function linePoints(durations) {
    return durations.map((value, bar) =>
        value === 0 ? null : { value, symbol: durations[bar - 1] || durations[bar + 1] ? 'none' : 'circle' },
    );
}

/**
 * Says in words what a chart shows, for those who cannot see it.
 *
 * @param {{key: string, label: string}|null} line of durations
 */
export function describeChart(title, series, numbers, line = null) {
    const totals = series.map(({ key, label }) => `${label} ${formatCount(numbers[key].reduce((sum, number) => sum + number, 0))}`);
    const highest = line === null ? 0 : Math.max(0, ...numbers[line.key]);

    return `${title}. ${totals.join(', ')}.${highest === 0 ? '' : ` Highest ${line.label} ${formatDuration(highest)}.`}`;
}
