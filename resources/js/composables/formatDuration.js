/**
 * Formats a duration in microseconds, such as "840 µs", "62 ms" or "1.9 s".
 */
export function formatDuration(microseconds) {
    if (microseconds < 1_000) {
        return `${microseconds} µs`;
    }

    const milliseconds = Math.round(microseconds / 1_000);

    return milliseconds < 1_000 ? `${milliseconds} ms` : `${(microseconds / 1_000_000).toFixed(1)} s`;
}
