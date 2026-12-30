const ERRORS = ['error', 'critical', 'alert', 'emergency'];

/**
 * What a log level counts as: "error", "warning", or "info" for every other, known or not. The same classes as in the chart.
 */
export function classOfLevel(level) {
    const name = level.toLowerCase();

    if (ERRORS.includes(name)) {
        return 'error';
    }

    return name === 'warning' ? 'warning' : 'info';
}
