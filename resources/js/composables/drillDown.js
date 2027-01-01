import { comparePeriods } from './comparePeriods.js';
import { countColumn, durationColumn } from './eventColumns.js';
import { changeQuery } from './changeQuery.js';
import { callerKind, callerName, executionHref, executionTypes, linkedExecution, linkedExecutionTitle } from './execution.js';
import { formatCount, formatHeadline, formatNumberOf } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatShare } from './formatPercent.js';
import { formatExactTime } from './formatTime.js';
import { periods as names } from './periods.js';
import { responseFigures, responseSeries } from './responses.js';

/*
 * The event types whose rows open, and whose groups have a page of their own, and users, who have one too. The page of all
 * groups, the open row and the page of one group read this, so that they cannot disagree.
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

/** @param {boolean} isOne whether these are of one exception, which is one group */
function exceptionFigures({ events, previous, groups, unhandled, unhandled_groups: unhandledGroups, handled, users }, period, isOne = false) {
    return [
        {
            label: 'Exceptions',
            value: formatHeadline(events),
            note: comparePeriods(events, previous, period),
            tone: events > previous ? 'warning' : undefined,
        },
        ...(isOne ? [] : [{ label: 'Groups', value: formatHeadline(groups) }]),
        {
            label: 'Unhandled',
            value: formatHeadline(unhandled),
            note: isOne ? undefined : `In ${formatNumberOf(unhandledGroups, ['group', 'groups'])}`,
            tone: unhandled > 0 ? 'error' : undefined,
        },
        { label: 'Handled', value: formatHeadline(handled), note: 'Reported and caught' },
        { label: 'Users affected', value: formatHeadline(users), note: 'Signed-in users only' },
    ];
}

function commandFigures({ events, previous, successful, failed, average, slowest, p95, p99 }, period) {
    return [
        { label: 'Command runs', value: formatHeadline(events), note: comparePeriods(events, previous, period) },
        { label: 'Successful', value: formatHeadline(successful), note: `${formatShare(successful, events)} of runs` },
        { label: 'Failed', value: formatHeadline(failed), note: 'Exit code other than 0', tone: failed > 0 ? 'error' : undefined },
        { label: 'Average duration', value: formatDuration(average), note: `Longest run ${formatDuration(slowest)}` },
        { label: 'p95 duration', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
    ];
}

function taskFigures({ events, previous, timed, processed, skipped, failed, average, p95 }, period) {
    // Nobody knows how long a run in the background took, and one that was skipped took no time.
    const duration = (microseconds) => (timed === 0 ? '–' : formatDuration(microseconds));

    return [
        { label: 'Task runs', value: formatHeadline(events), note: comparePeriods(events, previous, period) },
        { label: 'Processed', value: formatHeadline(processed), note: `${formatShare(processed, events)} of runs` },
        {
            label: 'Skipped',
            value: formatHeadline(skipped),
            note: 'Still running or filtered out',
            tone: skipped > 0 ? 'warning' : undefined,
        },
        {
            label: 'Failed',
            value: formatHeadline(failed),
            note: `${formatShare(failed, events)} of runs`,
            tone: failed > 0 ? 'error' : undefined,
        },
        { label: 'Average duration', value: duration(average), note: `p95 ${duration(p95)}` },
    ];
}

/**
 * Of mail and notifications.
 *
 * @param {string} label of the first figure
 * @param {{label: string, note: string}} distinct what the number of groups is called, where there are several
 */
const sentFigures =
    (label, distinct) =>
    ({ events, previous, groups, average, slowest, p95, p99 }, period, isOne = false) => [
        { label, value: formatHeadline(events), note: comparePeriods(events, previous, period) },
        ...(isOne ? [] : [{ ...distinct, value: formatHeadline(groups) }]),
        { label: 'Average send time', value: formatDuration(average), note: `Slowest send ${formatDuration(slowest)}` },
        { label: 'p95 send time', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
    ];

/** @param {boolean} isOne whether these are of one key */
function cacheFigures({ reads, previous, hits, misses, writes, deletes, groups }, period, isOne = false) {
    return [
        { label: 'Cache reads', value: formatHeadline(reads), note: comparePeriods(reads, previous, period) },
        { label: 'Hits', value: formatHeadline(hits), note: `${formatShare(hits, reads)} of reads` },
        {
            label: 'Misses',
            value: formatHeadline(misses),
            note: `${formatShare(misses, reads)} of reads`,
            tone: misses > 0 ? 'warning' : undefined,
        },
        { label: 'Writes', value: formatHeadline(writes), note: `Deletes ${formatCount(deletes)}` },
        ...(isOne ? [] : [{ label: 'Distinct keys', value: formatHeadline(groups), note: 'Grouped by key' }]),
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

const commandTones = { successful: 'ok', failed: 'error' };

/** Nobody knows how long a run in the background took. */
const isUntimed = (outcome) => outcome.endsWith('_untimed');
const timedOutcome = (outcome) => outcome.replace('_untimed', '');
const taskTones = { processed: 'ok', skipped: 'warning', failed: 'error' };

const cacheTones = { hit: 'ok', miss: 'warning', write_failed: 'error', delete_failed: 'error' };

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/*
 * The columns of one event. A width includes the space between columns. One with `leadsTo` is a link, and this gives the tooltip.
 * It leads to the execution of the event, or to the page of the environment whose path `path` gives. Either may be null. One with
 * `canBeLong` gives way in an open row, where the others are as wide as what they hold.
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
    canBeLong: true,
    cell: 'font-mono text-xs',
    format: linkedExecution,
    leadsTo: ({ execution }) => linkedExecutionTitle(execution),
};
const user = {
    key: 'user',
    label: 'User',
    canBeLong: true,
    path: ({ user_group: group }) => (group ? `users/${group}` : null),
    // The name again, because a long one is cut off.
    leadsTo: ({ user: name }) => name,
};
const duration = durationColumn('duration', 'Duration', 'w-[116px]');

/** Of a request its status, and of an exception whether it was handled. */
const outcome = {
    key: 'outcome',
    class: 'w-[100px]',
    format: (result) => (typeof result === 'number' ? formatStatus(result) : capitalise(result)),
    tone(result) {
        if (typeof result === 'number') {
            return toneOfStatus(result);
        }

        return result === 'handled' ? null : 'error';
    },
};
/** The lists of one user have one order. */
const timeOfUser = { ...time, sortable: false };
const durationOfUser = { ...duration, sortable: false };
const leadsToOfUser = { request: 'What happened during this request', exception: 'What happened around this exception' };

/** The number, the total time and the average of each row of the tables of callers and of work. */
const usage = [
    { ...countColumn('total', 'Count', 'w-[104px]'), sortable: false },
    { ...durationColumn('total_time', 'Total time', 'w-[116px]'), sortable: false },
    { ...durationColumn('average', 'Average', 'w-[108px]'), sortable: false },
];
const what = { cell: 'font-mono text-xs' };

/*
 * The tables on the page of one group: what ran its events, or what it ran itself. `leadsTo` gives the path of the page of a
 * row's group, or null.
 */
const callers = {
    prop: 'callers',
    title: 'Ran by',
    noun: ['caller', 'callers'],
    columns: [
        { key: 'kind', label: 'Kind', class: 'w-[138px]', cell: 'text-xs text-ink-secondary' },
        { ...what, key: 'name', label: 'Name' },
        ...usage,
    ],
    rowOf: (row) => ({ ...row, id: `${row.type}:${row.name}`, kind: callerKind(row), name: callerName(row), title: row.name || undefined }),
    leadsTo: ({ type, group }) => (group === null ? null : `${executionTypes[type].path}/${group}`),
};
const callersWithoutTime = { ...callers, columns: callers.columns.filter(({ key }) => !['total_time', 'average'].includes(key)) };

const ranQueries = {
    prop: 'queries',
    title: 'Queries it ran',
    noun: ['query', 'queries'],
    columns: [{ ...what, key: 'name', label: 'Query' }, { key: 'detail', label: 'Connection', class: 'w-[104px]', cell: 'truncate text-xs text-ink-muted' }, ...usage],
    rowOf: (row) => ({ ...row, id: row.group, name: row.label, title: row.label }),
    leadsTo: ({ group }) => `queries/${group}`,
};
const ranRequests = {
    prop: 'outgoing_requests',
    title: 'Outgoing requests it made',
    noun: ['host', 'hosts'],
    columns: [{ ...what, key: 'name', label: 'Host' }, ...usage],
    rowOf: ranQueries.rowOf,
    leadsTo: ({ group }) => `outgoing-requests/${group}`,
};

/** Those of one type. */
export function workTables({ covers, columns }) {
    if (covers) {
        return [ranQueries, ranRequests];
    }

    return [columns.some(({ key }) => key === 'duration') ? callers : callersWithoutTime];
}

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
        // The page of one group then lists the queries and outgoing requests that it ran, and no callers. This says what those
        // tables cover beside the group itself, or gives null (optional)
        covers: ({ route }) =>
            route === ''
                ? 'Covers unmatched requests of every method, and what was recorded before a route was known.'
                : 'Covers this route on all of its domains.',
        columns: [
            { ...time, leadsTo: () => 'What happened during this request' },
            status,
            { ...user, format: (name) => name ?? 'Guest' },
            duration,
        ],
    },
    queries: {
        title: 'Queries',
        source: 'Query',
        group: 'Query',
        nameOf: ({ query }) => query,
        additionOf: ({ connection }) => connection,
        // what the title cuts off or leaves out, in a box above the figures of one group (optional)
        whole: { label: 'Statement', of: ({ query }) => query },
        noun: 'runs of this query',
        lines: ['query', 'queries'],
        figures: queryFigures,
        // how many figures one group has, for the skeleton, unless there are five
        figureCount: 4,
        series: [{ key: 'total', label: 'Queries', colour: '--chart-bar' }],
        chartTitle: (period) => `Queries per ${names[period].unit}`,
        columns: [time, { key: 'connection', label: 'Connection', canBeLong: true, class: 'w-[88px]', cell: 'text-xs text-ink-muted' }, ranBy, duration],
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
        covers: () => 'Covers this job on all of its queues.',
        columns: [
            {
                ...time,
                leadsTo: ({ outcome }) => (outcome === 'queued' ? 'What queued this job' : 'What happened during this attempt'),
            },
            { key: 'outcome', label: 'Outcome', class: 'w-[130px]', format: capitalise, tone: (outcome) => outcomeTones[outcome] ?? null },
            { ...countColumn('attempt', 'Attempt', 'w-[84px]'), sortable: false, format: (attempt) => (attempt === null ? '–' : formatCount(attempt)) },
            { key: 'queue', label: 'Queue', canBeLong: true, class: 'pl-5', cell: 'pl-5 text-xs text-ink-muted' },
            duration,
        ],
    },
    exceptions: {
        title: 'Exceptions',
        source: 'Exception',
        group: 'Exception',
        nameOf: ({ exception }) => exception,
        additionOf: () => null,
        whole: { label: 'Thrown in', of: ({ location }) => location },
        noun: 'occurrences of this exception',
        lines: ['exception', 'exceptions'],
        figures: exceptionFigures,
        figureCount: 4,
        series: [
            { key: 'handled', label: 'Handled', colour: '--chart-bar' },
            { key: 'unhandled', label: 'Unhandled', colour: '--error' },
        ],
        chartTitle: (period) => `Exceptions per ${names[period].unit}`,
        // the width of the chart in an open row, where the columns below need more or less room than usual (optional)
        chartClass: 'w-[25%]',
        columns: [
            time,
            { key: 'message', label: 'Message', canBeLong: true },
            {
                key: 'handled',
                label: 'State',
                class: 'w-[100px]',
                format: (handled) => (handled ? 'Handled' : 'Unhandled'),
                tone: (handled) => (handled ? null : 'error'),
            },
            // One in a job or a command has no visitor at all, so nobody is not a guest.
            { ...user, class: 'w-[110px]', cell: 'truncate', format: (name) => name ?? '–' },
            { ...ranBy, class: 'w-[130px]' },
        ],
    },
    commands: {
        title: 'Commands',
        source: 'Command',
        group: 'Command',
        nameOf: ({ command }) => command,
        additionOf: () => null,
        noun: 'runs of this command',
        lines: ['run', 'runs'],
        figures: commandFigures,
        series: [
            { key: 'successful', label: 'Successful', colour: '--chart-bar' },
            { key: 'failed', label: 'Failed', colour: '--error' },
        ],
        chartTitle: (period) => `Command runs per ${names[period].unit}`,
        covers: () => null,
        chartClass: 'w-[46%]',
        columns: [
            { ...time, leadsTo: () => 'What happened during this run' },
            { key: 'outcome', label: 'Outcome', format: capitalise, tone: (outcome) => commandTones[outcome] ?? null },
            duration,
        ],
    },
    'scheduled-tasks': {
        title: 'Scheduled tasks',
        source: 'Scheduled task',
        group: 'Task',
        nameOf: ({ task }) => task,
        additionOf: ({ schedule }) => schedule,
        noun: 'runs of this task',
        lines: ['run', 'runs'],
        figures: taskFigures,
        series: [
            { key: 'processed', label: 'Processed', colour: '--chart-bar' },
            { key: 'skipped', label: 'Skipped', colour: '--warning' },
            { key: 'failed', label: 'Failed', colour: '--error' },
        ],
        chartTitle: (period) => `Task runs per ${names[period].unit}`,
        covers: () => 'Covers this task on all of its schedules.',
        chartClass: 'w-[46%]',
        columns: [
            {
                ...time,
                leadsTo: ({ outcome }) => `What happened during this run${isUntimed(outcome) ? ', which ended then' : ''}`,
            },
            {
                key: 'outcome',
                label: 'Outcome',
                format: (outcome) => `${capitalise(timedOutcome(outcome))}${isUntimed(outcome) ? ' in the background' : ''}`,
                tone: (outcome) => taskTones[timedOutcome(outcome)] ?? null,
            },
            duration,
        ],
    },
    mail: {
        title: 'Mail',
        source: 'Mail',
        group: 'Mailable',
        nameOf: ({ mailable }) => mailable || 'Mail without a mailable',
        additionOf: () => null,
        noun: 'mail of this kind',
        lines: ['message', 'messages'],
        figures: sentFigures('Mail sent', { label: 'Mailables', note: 'Grouped by class' }),
        figureCount: 3,
        series: [{ key: 'sent', label: 'Sent', colour: '--chart-bar' }],
        chartTitle: (period) => `Mail sent per ${names[period].unit}`,
        columns: [time, ranBy, duration],
    },
    notifications: {
        title: 'Notifications',
        source: 'Notification',
        group: 'Notification',
        nameOf: ({ notification }) => notification,
        additionOf: ({ channel }) => (channel === '' ? null : `${channel} channel`),
        noun: 'notifications of this kind',
        lines: ['notification', 'notifications'],
        figures: sentFigures('Notifications sent', { label: 'Notification types', note: 'Grouped by class and channel' }),
        figureCount: 3,
        series: [{ key: 'sent', label: 'Sent', colour: '--chart-bar' }],
        chartTitle: (period) => `Notifications sent per ${names[period].unit}`,
        columns: [time, ranBy, duration],
    },
    cache: {
        title: 'Cache',
        source: 'Cache',
        group: 'Key',
        nameOf: ({ key }) => key,
        additionOf: () => null,
        noun: 'events of this key',
        lines: ['event', 'events'],
        figures: cacheFigures,
        figureCount: 4,
        // Reads only, while the list has every event of the key.
        series: [
            { key: 'hits', label: 'Hits', colour: '--chart-bar' },
            { key: 'misses', label: 'Misses', colour: '--warning' },
        ],
        chartTitle: (period) => `Cache reads per ${names[period].unit}`,
        columns: [
            time,
            {
                key: 'event',
                label: 'Event',
                class: 'w-[130px]',
                format: (event) => capitalise(event.replaceAll('_', ' ')),
                tone: (event) => cacheTones[event] ?? null,
            },
            ranBy,
        ],
    },
    // A user has requests and exceptions, and a page that is not like that of a group.
    users: {
        title: 'Users',
        source: 'User',
        group: 'User',
        nameOf: ({ name }) => name,
        additionOf: ({ username }) => username || null,
        noun: 'requests or exceptions of this user',
        lines: ['event', 'requests and exceptions'],
        figures: ({ requests, exceptions }) => [
            { label: 'Requests', value: formatHeadline(requests) },
            { label: 'Exceptions', value: formatHeadline(exceptions), tone: exceptions > 0 ? 'error' : undefined },
        ],
        figureCount: 2,
        series: [{ key: 'requests', label: 'Requests', colour: '--chart-bar' }],
        chartTitle: (period) => `Requests per ${names[period].unit}`,
        columns: [
            { ...timeOfUser, leadsTo: ({ outcome: result }) => leadsToOfUser[typeof result === 'number' ? 'request' : 'exception'] },
            { ...outcome, label: 'Result' },
            { ...what, key: 'label', label: 'What', canBeLong: true },
            durationOfUser,
        ],
        // the tabs of the page of one user, by their name in the address
        lists: {
            requests: {
                label: 'Requests',
                lines: ['request', 'requests'],
                empty: 'No requests in this period.',
                columns: [
                    { ...timeOfUser, leadsTo: () => leadsToOfUser.request },
                    { ...outcome, label: 'Status' },
                    { ...what, key: 'label', label: 'Request' },
                    durationOfUser,
                ],
            },
            exceptions: {
                label: 'Exceptions',
                lines: ['exception', 'exceptions'],
                empty: 'No exceptions in this period.',
                columns: [
                    { ...timeOfUser, leadsTo: () => leadsToOfUser.exception },
                    { ...what, key: 'label', label: 'Exception', class: 'w-[34%]' },
                    { key: 'message', label: 'Message' },
                    { ...outcome, label: 'State' },
                ],
            },
        },
    },
};

/**
 * Where a column of an event with `leadsTo` leads, in the same period.
 *
 * @param {{path?: (event: object) => string|null}} column
 * @param {{execution: {id: string}|null}} event
 * @param {string} environment its UUID
 * @returns {string|null} null when there is no such page
 */
export function eventHref({ path }, event, environment, period) {
    if (!path) {
        return event.execution && executionHref(environment, event.execution.id, period);
    }

    const target = path(event);

    return target && changeQuery(`/environments/${environment}/${target}`, { period });
}
