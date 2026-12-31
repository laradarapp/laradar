import { comparePeriods } from './comparePeriods.js';
import { durationColumn } from './eventColumns.js';
import { executionName, shortExecutionName } from './execution.js';
import { formatHeadline, formatNumberOf } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatShare } from './formatPercent.js';
import { formatExactTime } from './formatTime.js';
import { periods as names } from './periods.js';
import { responseFigures, responseSeries } from './responses.js';

/*
 * The event types whose rows open, and whose groups have a page of their own. The page of all groups, the open row and the
 * page of one group read this, so that they cannot disagree.
 */

/** @param {boolean} isOne whether these are the runs of one query: it has one connection, and is the only distinct one */
function queryFigures({ events, previous, total_time: totalTime, average, slowest, p95, p99, groups }, period, isOne = false) {
    return [
        { label: 'Queries', value: formatHeadline(events), note: comparePeriods(events, previous, period) },
        { label: 'Total time', value: formatDuration(totalTime), note: isOne ? undefined : 'Across all connections' },
        { label: 'Average duration', value: formatDuration(average), note: `Slowest query ${formatDuration(slowest)}` },
        { label: 'p95 duration', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
        ...(isOne ? [] : [{ label: 'Distinct queries', value: formatHeadline(groups), note: 'Grouped by statement' }]),
    ];
}

function jobFigures({ queued, previous, attempts, processed, released, failed, average, p95 }, period) {
    // A job that was queued and never tried has taken no time that is known.
    const duration = (microseconds) => (attempts === 0 ? '–' : formatDuration(microseconds));

    return [
        { label: 'Queued', value: formatHeadline(queued), note: comparePeriods(queued, previous, period) },
        { label: 'Processed', value: formatHeadline(processed), note: `of ${formatNumberOf(attempts, ['attempt', 'attempts'])}` },
        { label: 'Released', value: formatHeadline(released), note: 'Put back to retry', tone: released > 0 ? 'warning' : undefined },
        {
            label: 'Failed',
            value: formatHeadline(failed),
            note: `${formatShare(failed, attempts)} of attempts`,
            tone: failed > 0 ? 'error' : undefined,
        },
        { label: 'Average duration', value: duration(average), note: `p95 ${duration(p95)}` },
    ];
}

/** A request without a response has the status 0. */
const formatStatus = (status) => (status === 0 ? 'Failed' : String(status));

function toneOfStatus(status) {
    if (status === 0 || status >= 500) {
        return 'error';
    }

    return status >= 400 ? 'warning' : 'ok';
}

/** A job that was only queued has none. */
const outcomeTones = { processed: 'ok', released: 'warning', failed: 'error' };

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/*
 * The columns of one event. A width includes the space between columns. One with `leadsTo` links to the execution of the event,
 * where that has a page, and this gives the tooltip.
 */
const time = {
    key: 'time',
    label: 'Time',
    class: 'w-[168px]',
    cell: 'font-mono text-xs whitespace-nowrap text-ink-muted',
    format: (moment) => formatExactTime(new Date(moment)),
    sortable: true,
};
const status = { key: 'status', label: 'Status', class: 'w-[100px]', format: formatStatus, tone: toneOfStatus };
const ranBy = {
    key: 'execution',
    label: 'Ran by',
    cell: 'font-mono text-xs',
    format: (execution) => {
        if (execution === null) {
            return '–';
        }

        // It may still run, and its record comes last.
        return execution.type === null ? 'Not recorded yet' : shortExecutionName(execution.type, execution.name);
    },
    leadsTo: ({ execution }) => (execution.type === null ? 'What is known of it' : executionName(execution.type, execution.name)),
};
const duration = durationColumn('duration', 'Duration', 'w-[116px]');

export const drillDown = {
    requests: {
        title: 'Requests',
        source: 'Request',
        // one group
        group: 'Route',
        // what a group is called, from the prop `group` or a row of the list
        nameOf: ({ method, route }) => (route === '' ? `${method} without a matching route` : `${method} ${route}`),
        // what else defines it, beside its name
        additionOf: () => null,
        // several of its events, as in "No requests to this route in the last hour"
        noun: 'requests to this route',
        // one line of the list, and several
        lines: ['request', 'requests'],
        // beside the chart; the third argument says whether they are of one group
        figures: (summary, period) => responseFigures('Requests', summary, period),
        series: responseSeries,
        chartTitle: (period) => `Requests by response per ${names[period].unit}`,
        columns: [
            { ...time, leadsTo: () => 'What happened during this request' },
            status,
            { key: 'user', label: 'User', format: (user) => user ?? 'Guest' },
            duration,
        ],
    },
    queries: {
        title: 'Queries',
        source: 'Query',
        group: 'Query',
        nameOf: ({ query }) => query,
        additionOf: ({ connection }) => connection,
        noun: 'runs of this query',
        lines: ['query', 'queries'],
        figures: queryFigures,
        series: [{ key: 'total', label: 'Queries', colour: '--chart-bar' }],
        chartTitle: (period) => `Queries per ${names[period].unit}`,
        columns: [time, { key: 'connection', label: 'Connection', class: 'w-[88px]', cell: 'text-xs text-ink-muted' }, ranBy, duration],
    },
    'outgoing-requests': {
        title: 'Outgoing requests',
        source: 'Outgoing request',
        group: 'Host',
        nameOf: ({ host }) => host,
        additionOf: () => null,
        noun: 'requests to this host',
        lines: ['request', 'requests'],
        figures: (summary, period) => responseFigures('Outgoing requests', summary, period),
        series: responseSeries,
        chartTitle: (period) => `Outgoing requests by response per ${names[period].unit}`,
        columns: [time, status, ranBy, duration],
    },
    jobs: {
        title: 'Jobs',
        source: 'Job',
        group: 'Job',
        nameOf: ({ job }) => job,
        additionOf: ({ queue }) => (queue === '' ? null : `${queue} queue`),
        noun: 'jobs of this class',
        // A job that was queued, and each attempt to run it.
        lines: ['event', 'events'],
        figures: jobFigures,
        series: [
            { key: 'processed', label: 'Processed', colour: '--chart-bar' },
            { key: 'released', label: 'Released', colour: '--warning' },
            { key: 'failed', label: 'Failed', colour: '--error' },
        ],
        chartTitle: (period) => `Job attempts per ${names[period].unit}`,
        columns: [
            {
                ...time,
                leadsTo: ({ outcome }) => (outcome === 'queued' ? 'What queued this job' : 'What happened during this attempt'),
            },
            { key: 'outcome', label: 'Outcome', class: 'w-[130px]', format: capitalise, tone: (outcome) => outcomeTones[outcome] ?? null },
            { key: 'queue', label: 'Queue', cell: 'text-xs text-ink-muted' },
            duration,
        ],
    },
};
