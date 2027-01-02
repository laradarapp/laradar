import { formatCount, formatNumberOf } from './formatCount.js';
import { formatMoment } from './formatTime.js';
import { shortClassName } from './shortClassName.js';

const MOST_NAMED = 3;

/** The first few of many, such as "Import (8), Export (2) and more". */
function namesOf({ top, number }) {
    const names = top.slice(0, MOST_NAMED).map(({ label, count }) => `${shortClassName(label)} (${formatCount(count)})`);
    const hasMore = (number ?? top.length) > names.length;

    return names.join(', ') + (hasMore ? ' and more' : '');
}

/** One finding that stands for many has their number, and every other one what it is about. */
const ofMany = (data, noun) => ({ what: formatNumberOf(data.number, noun), place: namesOf(data), figure: formatCount(data.number) });

/*
 * For each trigger its name, the page with all events of the kind, and a function of what was found, which gives
 * { what, place, figure }. The mail says the same in App\Actions\Alerts\DescribeMessageAction.
 */
const triggers = {
    new_exception: {
        name: 'New exception',
        path: 'exceptions',
        describe: (data) =>
            data.top
                ? ofMany(data, ['new exception', 'new exceptions'])
                : { what: data.label, place: data.place, figure: formatNumberOf(data.count, ['time', 'times']) },
    },
    failed_jobs: {
        name: 'Failed jobs',
        path: 'jobs',
        describe: (data) => ({
            what: formatNumberOf(data.count, ['failed job', 'failed jobs']),
            place: namesOf(data),
            figure: formatCount(data.count),
        }),
    },
    failed_task: {
        name: 'Failed task',
        path: 'scheduled-tasks',
        describe: (data) =>
            data.top
                ? ofMany(data, ['failed task', 'failed tasks'])
                : { what: data.label, place: data.place, figure: formatNumberOf(data.count, ['time', 'times']) },
    },
    server_errors: {
        name: '5xx responses',
        path: 'requests',
        describe: ({ share, count, requests }) => ({
            what: `${share}% of requests answered with an error of the server`,
            place: `${formatCount(count)} of ${formatCount(requests)} requests`,
            figure: `${share}%`,
        }),
    },
    no_events: {
        name: 'No events',
        path: 'overview',
        describe: ({ hours, last_event_at: at }) => ({
            what: `No events for ${formatNumberOf(hours, ['hour', 'hours'])}`,
            place: `The last one arrived on ${formatMoment(new Date(at))}`,
            figure: formatNumberOf(hours, ['hour', 'hours']),
        }),
    },
};

/** Who was told about a finding. null, when nobody had asked, says nothing. */
const deliveries = {
    sent: { text: 'Sent', tone: 'ok' },
    waiting: { text: 'Waiting', tone: null },
    failed: { text: 'Not delivered', tone: 'warning' },
};

/**
 * A row of the list of alerts.
 *
 * @param {{id: number, trigger: string, hour: string, data: object, told: string|null}} finding
 * @param {string} environment its uuid
 */
export function describeFinding({ id, trigger, hour, data, told }, environment) {
    const { name, path, describe } = triggers[trigger];

    return {
        id,
        trigger: name,
        hour: formatMoment(new Date(hour)),
        told: deliveries[told] ?? null,
        href: `/environments/${environment}/${path}${data.group ? `/${data.group}` : ''}`,
        ...describe(data),
    };
}
