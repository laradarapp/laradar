/*
 * Times are shown in the browser's time zone. Formats are made on each call, because that zone can change.
 */
const format = (time, options) => new Intl.DateTimeFormat('en-GB', options).format(time);

const DATE = { day: 'numeric', month: 'short' };
const CLOCK = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };

function isSameDay(time, now) {
    return format(time, { dateStyle: 'short' }) === format(now, { dateStyle: 'short' });
}

/**
 * Formats a time as "14:02".
 */
export function formatClock(time) {
    return format(time, CLOCK);
}

/**
 * Formats a time to the millisecond, such as "14:02:11.482", with the date before it unless that is today.
 */
export function formatExactTime(time, now = new Date()) {
    const clock = format(time, { ...CLOCK, second: '2-digit', fractionalSecondDigits: 3 });

    return isSameDay(time, now) ? clock : `${format(time, DATE)} ${clock}`;
}

/**
 * Formats a day in full, such as "14 March 2026".
 */
export function formatDate(time) {
    return format(time, { day: 'numeric', month: 'long', year: 'numeric' });
}

/**
 * Formats a time of the last few months in words, such as "26 December at 09:14".
 */
export function formatMoment(time) {
    return `${format(time, { day: 'numeric', month: 'long' })} at ${formatClock(time)}`;
}

/**
 * Formats the start of a bar: its time while the bars are short, and its date when they span days.
 *
 * @param {number} width of a bar, in seconds
 */
export function formatBucket(time, width) {
    return format(time, width <= 3_600 ? CLOCK : DATE);
}

/**
 * Formats the time that a bar covers, such as "31 Dec, 16:00 to 17:00", or "31 Dec" for a whole day. Bars start at whole
 * days in UTC, so elsewhere a day has its hours: "31 Dec, 02:00 to 1 Jan, 02:00".
 *
 * @param {Date} start
 * @param {number} width in seconds
 * @param {boolean} isLast whether the bar is not over yet
 */
export function formatSpan(start, width, isLast = false) {
    const until = new Date(start.getTime() + width * 1_000);
    const from = `${format(start, DATE)}, ${formatClock(start)}`;

    if (isLast) {
        return `${from} to now`;
    }

    if (width === 86_400 && formatClock(start) === '00:00' && formatClock(until) === '00:00') {
        return format(start, DATE);
    }

    return `${from} to ${isSameDay(start, until) ? '' : `${format(until, DATE)}, `}${formatClock(until)}`;
}

/**
 * Formats a time as its distance from now, such as "Just now", "4 min ago", "2 hr ago" or "3 days ago".
 */
export function formatAgo(time, now = new Date()) {
    const minutes = Math.floor((now - time) / 60_000);

    if (minutes < 1) {
        return 'Just now';
    }

    if (minutes < 60) {
        return `${minutes} min ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} hr ago`;
    }

    const days = Math.floor(hours / 24);

    return days === 1 ? '1 day ago' : `${days} days ago`;
}

/**
 * Formats a coming time as its distance from now, such as "In 6 days", "In 2 hr" or "In 4 min".
 */
export function formatUntil(time, now = new Date()) {
    const minutes = Math.max(0, Math.floor((time - now) / 60_000));

    if (minutes < 60) {
        return `In ${minutes} min`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `In ${hours} hr`;
    }

    const days = Math.floor(hours / 24);

    return days === 1 ? 'In 1 day' : `In ${days} days`;
}
