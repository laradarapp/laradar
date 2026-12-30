/**
 * Formats a duration in microseconds, such as "840 µs", "3.1 ms", "62 ms", "1.9 s" or "8 h 6 min".
 */
export function formatDuration(microseconds) {
    if (microseconds < 1_000) {
        return `${microseconds} µs`;
    }

    // Rounded first, so that 999.9 ms becomes 1 s and not 1000 ms.
    const milliseconds = round(microseconds / 1_000);

    if (milliseconds < 1_000) {
        return `${milliseconds} ms`;
    }

    const seconds = round(microseconds / 1_000_000);

    if (seconds < 60) {
        return `${seconds} s`;
    }

    const minutes = Math.round(microseconds / 60_000_000);
    const hours = Math.floor(minutes / 60);

    if (hours === 0) {
        return `${minutes} min`;
    }

    return minutes % 60 === 0 ? `${hours.toLocaleString('en-GB')} h` : `${hours.toLocaleString('en-GB')} h ${minutes % 60} min`;
}

/**
 * One decimal below ten, and none from there on.
 */
function round(value) {
    return value < 9.95 ? Math.round(value * 10) / 10 : Math.round(value);
}
