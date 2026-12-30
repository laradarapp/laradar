import { formatAgo } from './formatTime.js';

const DAY = 86_400_000;

/**
 * Says whether an environment is receiving events. This is the one place that decides it: the last event is less than a
 * day old. Longer than the 90 days for which that is known looks like never.
 *
 * @param {string|null} lastEventAt
 * @returns {{state: 'receiving'|'quiet'|'never', text: string}} the text is the age of the event only while receiving
 */
export function describeReceiving(lastEventAt, now = new Date()) {
    if (lastEventAt === null) {
        return { state: 'never', text: 'No events received' };
    }

    const time = new Date(lastEventAt);
    const days = Math.floor((now - time) / DAY);

    return days < 1
        ? { state: 'receiving', text: formatAgo(time, now) }
        : { state: 'quiet', text: `No events for ${days === 1 ? '1 day' : `${days} days`}` };
}

/** The colour of the dot beside it. */
export const receivingDots = { receiving: 'bg-ok', quiet: 'bg-warning', never: 'bg-ink-faint' };
