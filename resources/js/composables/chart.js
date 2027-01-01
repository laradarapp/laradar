import { formatCount } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatBucket, formatSpan } from './formatTime.js';

/** How many bars share a label, by the number of bars: hours by three, half days by two days, and so on. */
const BARS_PER_LABEL = { 60: 10, 24: 3, 28: 4, 30: 5, 90: 15 };

/** What a character of a label takes at most, on average, in the size that AppEventChart gives it, and the least space between two. */
const CHARACTER_PIXELS = 6.5;
const LABEL_GAP = 6;
const spaceOf = (text) => text.length * CHARACTER_PIXELS + LABEL_GAP;

/**
 * The labels below a chart, each at the left edge of its bar, with the width in pixels from which the chart has room for it. In a
 * narrower chart every second label goes, then every second of the rest, and so does one that would run into "now".
 *
 * @param {number[]} starts of the bars, in seconds
 * @param {number} width of a bar, in seconds
 * @returns {{left: number, text: string, from: number}[]} the position in percent
 */
export function chartLabels(starts, width) {
    const step = BARS_PER_LABEL[starts.length] ?? starts.length;
    const labels = starts.filter((_, index) => index % step === 0).map((start) => formatBucket(new Date(start * 1_000), width));
    const longest = Math.max(0, ...labels.map(spaceOf));

    return labels.map((text, index) => {
        const left = (index * step) / starts.length;
        // How many places away the next label is in the narrowest chart that still has this one: 1 for every odd one, 2 for 2
        // and 6, 4 for 4. The first one always stays.
        const stride = index & -index || labels.length;
        const besideOthers = (longest * starts.length) / (stride * step);
        const besideNow = spaceOf(`${text}now`) / (1 - left);

        return { left: left * 100, text, from: Math.ceil(Math.max(besideOthers, besideNow)) };
    });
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

/**
 * Says what one bar stands for, with the point of the line below it.
 *
 * @param {{starts: number[], series: Record<string, number[]>}} chart the recorded numbers, not the drawn ones
 * @param {{key: string, label: string, colour: string}[]} series
 * @param {{key: string, label: string, colour: string}|null} line of durations
 * @param {number} width of a bar, in seconds
 * @param {number} index of the bar
 * @returns {{time: string, rows: {label: string, value: string, colour?: string}[]}}
 */
export function describeBar(chart, series, line, width, index) {
    const numbers = series.map(({ key }) => chart.series[key][index]);
    const rows = series.map(({ label, colour }, part) => ({ label, value: formatCount(numbers[part]), colour }));

    if (series.length > 1) {
        rows.push({ label: 'Total', value: formatCount(numbers.reduce((sum, number) => sum + number, 0)) });
    }

    if (line !== null) {
        const duration = chart.series[line.key][index];
        // Nothing was timed, which is not the same as no time at all.
        rows.push({ label: line.label, value: duration === 0 ? '–' : formatDuration(duration), colour: line.colour });
    }

    return { time: formatSpan(new Date(chart.starts[index] * 1_000), width, index === chart.starts.length - 1), rows };
}

/**
 * The settings of ECharts for a label under the pointer. It belongs to the whole column, so a thin or an empty bar has one
 * too. Its own box is invisible: hoverLabel() draws one in the colours of the page.
 */
export const tooltip = {
    trigger: 'axis',
    axisPointer: { type: 'none' },
    transitionDuration: 0,
    backgroundColor: 'transparent',
    borderWidth: 0,
    padding: 0,
    extraCssText: 'max-width: 100%; box-shadow: none; white-space: normal; overflow-wrap: anywhere;',
};

/**
 * The HTML of such a label. Nothing is escaped, so give it only names from our own code and formatted numbers, never
 * anything that was recorded.
 *
 * @param {string} time
 * @param {{label: string, value?: string, colour?: string}[]} rows the colour is a CSS variable
 */
export function hoverLabel(time, rows) {
    const swatch = (colour) => `<span class="size-2 shrink-0 rounded-[2px]" style="background-color: var(${colour})"></span>`;
    const lines = rows.map(
        ({ label, value, colour }) =>
            `<div class="flex items-center justify-between gap-4"><span class="flex items-center gap-1.5 text-ink-muted">${colour ? swatch(colour) : ''}${label}</span>` +
            `${value === undefined ? '' : `<span class="font-medium tabular-nums">${value}</span>`}</div>`,
    );

    return `<div class="rounded-md border border-line bg-surface px-2.5 py-2 text-left font-sans text-xs text-ink shadow-lg"><div class="mb-1 font-semibold">${time}</div>${lines.join('')}</div>`;
}

const POINTER_GAP = 12;

/**
 * Where to put a label beside the pointer, so that it stays inside a card: to the right of the pointer and below it, or on
 * the other side where there is no room.
 *
 * @param {[number, number]} pointer
 * @param {[number, number]} size of the label
 * @param {{left: number, top: number, right: number, bottom: number}} card in the same coordinates as the pointer
 * @returns {[number, number]} the upper left corner of the label
 */
export function placeLabel([x, y], [width, height], { left, top, right, bottom }) {
    const place = (pointer, length, start, end) => {
        const after = pointer + POINTER_GAP;

        return Math.max(start, after + length <= end ? after : Math.min(pointer - POINTER_GAP, end) - length);
    };

    return [place(x, width, left, right), place(y, height, top, bottom)];
}
