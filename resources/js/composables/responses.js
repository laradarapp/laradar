import { comparePeriods } from './comparePeriods.js';
import { formatHeadline } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatShare } from './formatPercent.js';

/*
 * Requests and outgoing requests are shown the same way: by the class of their response.
 */

export const responseSeries = [
    { key: 'success', label: '1/2/3xx', colour: '--chart-bar' },
    { key: 'client_errors', label: '4xx', colour: '--warning' },
    { key: 'server_errors', label: '5xx', colour: '--error' },
];

/**
 * @param {string} label of the first figure
 * @param {object|null|undefined} summary null or undefined while there are no figures
 * @param {string} period such as "24H"
 */
export function responseFigures(label, summary, period) {
    if (!summary) {
        return [];
    }

    return [
        { label, value: formatHeadline(summary.events), note: comparePeriods(summary.events, summary.previous, period) },
        {
            label: '4xx responses',
            value: formatHeadline(summary.client_errors),
            note: `${formatShare(summary.client_errors, summary.events)} of requests`,
        },
        {
            label: '5xx responses',
            value: formatHeadline(summary.server_errors),
            note: `${formatShare(summary.server_errors, summary.events)} of requests`,
            tone: summary.server_errors > 0 ? 'error' : undefined,
        },
        {
            label: 'Average duration',
            value: formatDuration(summary.average),
            note: `Slowest request ${formatDuration(summary.slowest)}`,
        },
        { label: 'p95 duration', value: formatDuration(summary.p95), note: `p99 ${formatDuration(summary.p99)}` },
    ];
}
