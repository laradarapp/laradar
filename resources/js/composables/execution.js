import { changeQuery } from './changeQuery.js';
import { formatDuration } from './formatDuration.js';
import { formatDate, formatExactTime } from './formatTime.js';
import { shortClassName } from './shortClassName.js';

/*
 * An execution is one request, job attempt, command or run of a scheduled task.
 */

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/** The page of each type, what the way back to its group is called, and how it is called itself in a sentence. */
export const executionTypes = {
    request: { path: 'requests', backLabel: 'All requests to this route', noun: 'request' },
    job: { path: 'jobs', backLabel: 'All events of this job', noun: 'attempt' },
    command: { path: 'commands', backLabel: 'All runs of this command', noun: 'command' },
    scheduled_task: { path: 'scheduled-tasks', backLabel: 'All runs of this task', noun: 'run' },
};

/** A request is named by its method and path. Other executions also need their kind, such as "Scheduled task". */
export function executionName(type, name) {
    return type === 'request' && name !== '' ? name : `${capitalise(type.replaceAll('_', ' '))} ${name}`.trim();
}

/** The same with the class of a job alone. The whole name belongs in the tooltip. */
export function shortExecutionName(type, name) {
    return executionName(type, type === 'job' ? shortClassName(name) : name);
}

/** The kind of what ran an event, such as "Scheduled task". */
export const callerKind = ({ type }) => (type === null ? '–' : capitalise(type.replaceAll('_', ' ')));

/** Its name, with the class of a job alone. Events from an older beacon do not say what ran them. */
export function callerName({ type, name }) {
    if (type === null) {
        return 'Not recorded';
    }

    if (type === 'request' && name === '') {
        return 'Requests without a route';
    }

    return type === 'job' ? shortClassName(name) : name;
}

/**
 * What ran one event, as its own record says, and the whole of it for the tooltip.
 *
 * @param {{execution_type: string|null, execution_name: string}} event
 */
export const eventRanBy = ({ execution_type: type, execution_name: name }) =>
    type === null ? { text: 'Not recorded' } : { text: shortExecutionName(type, name), title: executionName(type, name) };

/**
 * What to call an execution that another page leads to.
 *
 * @param {{type: string|null, name: string|null}|null} execution without a type when it has no record of its own: it may
 *     still run, and its record comes last
 */
export function linkedExecution(execution) {
    if (execution === null) {
        return '–';
    }

    return execution.type === null ? 'Not recorded yet' : shortExecutionName(execution.type, execution.name);
}

/** The tooltip of that link. */
export const linkedExecutionTitle = ({ type, name }) => (type === null ? 'What is known of it' : executionName(type, name));

/** The address of its page, over the same period as this one. */
export const executionHref = (environment, id, period) => changeQuery(`/environments/${environment}/executions/${id}`, { period });

/**
 * What the recorded moment of an execution is. A task without a duration ran in the background, and is stamped with its end,
 * or it was skipped.
 */
export function momentLabel({ type, result, duration }) {
    if (type !== 'scheduled_task' || duration !== null) {
        return 'Started';
    }

    return result === 'skipped' ? 'Skipped' : 'Ended';
}

function durationFigure({ result, duration }) {
    if (duration !== null) {
        return { label: 'Duration', value: formatDuration(duration) };
    }

    return { label: 'Duration', value: '–', note: result === 'skipped' ? 'It did not run' : 'Ran in the background' };
}

/** Who sent a request. */
const userFigure = ({ user, user_group: group }, hrefOf) => ({ label: 'User', value: user ?? 'Guest', href: group ? hrefOf(`users/${group}`) : undefined });

/** What queued the job of an attempt. None is stored for a job that ran synchronously. */
function queuedByFigure(queuedBy, hrefOf) {
    const figure = { label: 'Queued by', value: linkedExecution(queuedBy) };

    return queuedBy === null
        ? { ...figure, note: 'Not recorded' }
        : { ...figure, href: hrefOf(`executions/${queuedBy.id}`), title: linkedExecutionTitle(queuedBy) };
}

/** What a beacon records since it can. */
const recordedFigure = (label, value) => (value === null ? { label, value: '–', note: 'Not recorded' } : { label, value: String(value) });

/**
 * The figures of an execution that has a record of its own, for AppSummaryStrip.
 *
 * @param {object} execution
 * @param {(path: string) => string} hrefOf the address of a page of the environment, such as "jobs"
 */
export function executionFigures(execution, hrefOf) {
    // Only for reading. A time holds no microseconds, so nothing is computed from it.
    const moment = new Date(execution.moment / 1_000);

    return [
        { label: execution.type === 'request' ? 'Status' : 'Outcome', value: capitalise(execution.result) },
        durationFigure(execution),
        { label: momentLabel(execution), value: formatExactTime(moment, moment), note: formatDate(moment) },
        ...{
            request: () => [userFigure(execution, hrefOf)],
            job: () => [
                recordedFigure('Attempt', execution.attempt),
                { label: 'Queue', value: execution.queue || '–', note: execution.job_id ? `Job ${execution.job_id}` : undefined, hasLongNote: true },
                queuedByFigure(execution.queued_by, hrefOf),
            ],
            command: () => [],
            scheduled_task: () => [{ label: 'Schedule', value: execution.expression || '–' }],
        }[execution.type](),
        recordedFigure('Server', execution.server),
    ];
}

/** What a line of the timeline is, and the path of the page of its group. Log lines have none. */
export const lineKinds = {
    query: { word: 'Query', path: 'queries' },
    outgoing_request: { word: 'Outgoing request', path: 'outgoing-requests' },
    queued_job: { word: 'Queued job', path: 'jobs' },
    cache_event: { word: 'Cache', path: 'cache' },
    log: { word: 'Log' },
    exception: { word: 'Exception', path: 'exceptions' },
    mail: { word: 'Mail', path: 'mail' },
    notification: { word: 'Notification', path: 'notifications' },
};

const openNames = { log: 'Log line', exception: 'Stack trace of', query: 'Query', outgoing_request: 'Outgoing request to' };

/** What opens below a line, for the name of its button, or null if nothing does. */
export const lineOpens = ({ kind, open, label }) => (open ? `${openNames[kind]} ${label}` : null);

/** What to call a line. Mail without a class of its own, such as a raw text, has no label. */
export const lineLabel = ({ kind, label }) => (kind === 'mail' && label === '' ? 'Mail' : label);

export function lineDetail({ kind, detail }) {
    // A request without a response.
    if (kind === 'outgoing_request' && detail === '0') {
        return 'Failed';
    }

    return ['cache_event', 'log'].includes(kind) ? capitalise(detail.replaceAll('_', ' ')) : detail;
}

/**
 * The end of a tooltip whose text goes on.
 *
 * @param {string} how the reader gets to the rest
 */
export const cutHere = (how) => `… (cut here: ${how} to see all of it)`;

/**
 * The tooltips of both. A line has only the beginning of a long text, such as a statement or a message, and then says where the
 * rest is.
 *
 * @param {{open?: string|null, is_label_cut?: boolean, is_detail_cut?: boolean}} line `open` is there for one that opens in
 *     place. All others with a long text lead to a page that has it
 */
export const lineTitles = (line) => {
    const rest = cutHere(line.open ? 'open this line' : 'follow the link');

    return {
        label: lineLabel(line) + (line.is_label_cut ? rest : ''),
        detail: lineDetail(line) + (line.is_detail_cut ? rest : ''),
    };
};

/**
 * What a line that opens already has of its text, as props of what it opens: AppLogLine or AppStackTrace.
 */
export function beginningOf({ kind, label, detail, is_label_cut: isLabelCut, is_detail_cut: isDetailCut }) {
    return kind === 'log'
        ? { level: detail, message: label + (isLabelCut ? '…' : '') }
        : { message: detail.replace(/^(Handled|Unhandled): /, '') + (isDetailCut ? '…' : '') };
}

/**
 * The attempts to run a queued job, the latest first.
 *
 * @param {{total: number, rows: {id: string|null, outcome: string, attempt: number|null, moment: number}[]}} attempts moments in
 *     microseconds
 * @returns {{id: string|null, text: string, title: string}[]} an older beacon does not record the number
 */
export const describeAttempts = ({ rows }) =>
    rows.map(({ id, outcome, attempt, moment }) => ({
        id,
        text: attempt === null ? capitalise(outcome) : `Attempt ${attempt} · ${capitalise(outcome)}`,
        // Only for reading, as above.
        title: `Attempt that started ${formatExactTime(new Date(moment / 1_000))}`,
    }));

/**
 * Where to draw a line on a track as long as the execution, in percent.
 *
 * @param {{offset: number, duration: number|null}} line in microseconds
 * @param {number|null} total the duration of the execution
 * @returns {{left: number, width: number|null}|null} a width of null is a dot: the line has no duration, or lies after the
 *     end, as work after the response does. null when there is nothing to be proportional to
 */
export function placeLine({ offset, duration }, total) {
    if (!total) {
        return null;
    }

    if (offset >= total) {
        return { left: 100, width: null };
    }

    const left = (offset / total) * 100;

    return { left, width: duration === null ? null : Math.min((duration / total) * 100, 100 - left) };
}

/** The same in words, for the tooltip of the browser. */
export function describeLine({ kind, offset, duration }) {
    return `${lineKinds[kind].word}, after ${formatDuration(offset)}${duration === null ? '' : `, took ${formatDuration(duration)}`}`;
}
