import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { barLengths, chartLabels, describeBar, describeChart, hoverLabel, linePoints, placeLabel } from './chart.js';

afterEach(() => vi.unstubAllEnvs());

const starts = (count, width) => Array.from({ length: count }, (_, index) => Date.UTC(2026, 11, 1) / 1_000 + index * width);

it.each([
    [60, 60, ['00:00', '00:10', '00:20', '00:30', '00:40', '00:50']],
    [24, 3_600, ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00']],
    [28, 21_600, ['1 Dec', '2 Dec', '3 Dec', '4 Dec', '5 Dec', '6 Dec', '7 Dec']],
    [90, 86_400, ['1 Dec', '16 Dec', '31 Dec', '15 Jan', '30 Jan', '14 Feb']],
])('labels %i bars of %i seconds', (count, width, expected) => {
    vi.stubEnv('TZ', 'UTC');

    expect(chartLabels(starts(count, width), width).map((label) => label.text)).toEqual(expected);
});

it('puts a label at the left edge of its bar', () => {
    expect(chartLabels(starts(24, 3_600), 3_600)[2].left).toBe(25);
});

/** The labels of a chart of a width in pixels. */
const labelsAt = (pixels, count, width) => chartLabels(starts(count, width), width).filter(({ from }) => pixels >= from).map(({ text }) => text);

it.each([
    [700, ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00']],
    // The last one would run into "now".
    [400, ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00']],
    [290, ['00:00', '06:00', '12:00', '18:00']],
    [180, ['00:00', '06:00', '12:00']],
    [100, ['00:00']],
])('leaves out labels that have no room in a chart of %i pixels', (pixels, expected) => {
    vi.stubEnv('TZ', 'UTC');

    expect(labelsAt(pixels, 24, 3_600)).toEqual(expected);
});

it.each([
    [60, 60],
    [24, 3_600],
    [28, 21_600],
    [28, 43_200],
    [30, 86_400],
    [60, 86_400],
    [90, 86_400],
])('keeps the labels of %i bars of %i seconds apart from each other and from "now" at every width', (count, width) => {
    vi.stubEnv('TZ', 'UTC');
    const end = ({ left, text }, pixels) => (left / 100) * pixels + text.length * 6.5;

    for (let pixels = 150; pixels < 1_200; pixels++) {
        const shown = chartLabels(starts(count, width), width).filter(({ from }) => pixels >= from);

        expect(shown.length).toBeGreaterThan(1);
        shown.forEach((label, index) => {
            const next = shown[index + 1] ? (shown[index + 1].left / 100) * pixels : pixels - 3 * 6.5;

            expect(next - end(label, pixels)).toBeGreaterThanOrEqual(5.9);
        });
    }
});

it('describes a chart by its totals', () => {
    const series = [
        { key: 'hits', label: 'Hits' },
        { key: 'misses', label: 'Misses' },
    ];

    expect(describeChart('Cache reads per hour', series, { hits: [1_000, 0, 204], misses: [0, 0, 0] })).toBe(
        'Cache reads per hour. Hits 1,204, Misses 0.',
    );
});

it('describes a line by its highest value, if there is one', () => {
    const series = [{ key: 'success', label: '1/2/3xx' }];
    const line = { key: 'p95', label: 'p95 duration' };

    expect(describeChart('Requests', series, { success: [1, 0, 2], p95: [62_000, 0, 1_400_000] }, line)).toBe(
        'Requests. 1/2/3xx 3. Highest p95 duration 1.4 s.',
    );
    expect(describeChart('Requests', series, { success: [0], p95: [0] }, line)).toBe('Requests. 1/2/3xx 0.');
});

it('has no point for a bar without requests, and shows one that stands alone', () => {
    const joined = (value) => ({ value, symbol: 'none' });
    const alone = (value) => ({ value, symbol: 'circle' });

    expect(linePoints([5, 0, 7, 8, 0, 9, 0])).toEqual([alone(5), null, joined(7), joined(8), null, alone(9), null]);
    expect(linePoints([0, 0, 4])).toEqual([null, null, alone(4)]);
});

it('draws a quiet hour beside a busy one so that a few errors neither vanish nor look like all of it', () => {
    // One pixel for every 10 requests. The hours: a busy one, three successes and an error, only successes, nothing,
    // and only an error.
    const [success, warning, error] = barLengths(
        [
            [999, 3, 4, 0, 0],
            [0, 0, 0, 0, 0],
            [1, 1, 0, 0, 1],
        ],
        100,
    );

    expect(success).toEqual([999, 40, 40, null, null]);
    expect(warning).toEqual([null, null, null, null, null]);
    expect(error).toEqual([20, 20, null, null, 40]);
});

it('keeps the numbers wherever they are long enough', () => {
    expect(barLengths([[50, 30], [20, 40]], 100)).toEqual([[50, 30], [20, 40]]);
    expect(barLengths([[0, 0]], 100)).toEqual([[null, null]]);
    expect(barLengths([], 100)).toEqual([]);
});

describe('the label of a bar', () => {
    const series = [
        { key: 'success', label: '1/2/3xx', colour: '--chart-bar' },
        { key: 'errors', label: '5xx', colour: '--error' },
    ];
    const line = { key: 'p95', label: 'p95 duration', colour: '--ink-muted' };
    const chart = {
        starts: starts(3, 3_600),
        series: { success: [12_345, 0, 7], errors: [1, 0, 0], p95: [312_000, 0, 840] },
    };

    beforeEach(() => vi.stubEnv('TZ', 'UTC'));

    it('names each series with what was recorded, and adds them up', () => {
        // Drawn longer than it is.
        expect(barLengths([chart.series.success, chart.series.errors], 176)[1][0]).toBeGreaterThan(1);

        expect(describeBar(chart, series, line, 3_600, 0)).toEqual({
            time: '1 Dec, 00:00 to 01:00',
            rows: [
                { label: '1/2/3xx', value: '12,345', colour: '--chart-bar' },
                { label: '5xx', value: '1', colour: '--error' },
                { label: 'Total', value: '12,346' },
                { label: 'p95 duration', value: '312 ms', colour: '--ink-muted' },
            ],
        });
    });

    it('has a label for a bar without events, whose duration nobody knows', () => {
        expect(describeBar(chart, series, line, 3_600, 1).rows.map(({ value }) => value)).toEqual(['0', '0', '0', '–']);
    });

    it('has no total of a single series, and no line where there is none', () => {
        expect(describeBar(chart, series.slice(0, 1), null, 3_600, 2)).toEqual({
            time: '1 Dec, 02:00 to now',
            rows: [{ label: '1/2/3xx', value: '7', colour: '--chart-bar' }],
        });
    });

    it('is written with the colour of each series', () => {
        const html = hoverLabel('1 Dec', [{ label: '5xx', value: '1', colour: '--error' }, { label: '3 events' }]);

        expect(html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()).toBe('1 Dec 5xx 1 3 events');
        expect(html.match(/var\([^)]*\)/g)).toEqual(['var(--error)']);
    });
});

describe('the place of a label', () => {
    const card = { left: -500, top: -100, right: 200, bottom: 60 };

    it.each([
        ['right of the pointer and below it', [0, 0], [12, 12]],
        ['left of it near the right edge', [150, 0], [38, 12]],
        ['above it near the lower edge', [0, 30], [12, -22]],
        ['on the other side of both in the corner', [200, 60], [88, 8]],
        ['touching both edges', [88, 8], [100, 20]],
        ['inside when the pointer is at the upper left', [-500, -100], [-488, -88]],
    ])('is %s', (_, pointer, expected) => {
        const [x, y] = placeLabel(pointer, [100, 40], card);

        expect([x, y]).toEqual(expected);
        expect(x >= card.left && x + 100 <= card.right && y >= card.top && y + 40 <= card.bottom).toBe(true);
    });

    it('starts at the left and upper edge when it is larger than the card', () => {
        expect(placeLabel([0, 0], [900, 300], card)).toEqual([-500, -100]);
    });

    it('stays inside when there is room on neither side of the pointer', () => {
        expect(placeLabel([0, 0], [690, 40], card)[0]).toBe(-500);
    });
});
