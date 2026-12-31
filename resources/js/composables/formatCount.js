const whole = new Intl.NumberFormat('en-GB');
const millions = new Intl.NumberFormat('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * Formats a number in full, such as "1,804,220".
 */
export function formatCount(count) {
    return whole.format(count);
}

/**
 * Formats a number for a headline: in full below a million, and then as "1.28M".
 */
export function formatHeadline(count) {
    if (count < 1_000_000) {
        return formatCount(count);
    }

    return count < 999_995_000 ? `${millions.format(count / 1_000_000)}M` : `${millions.format(count / 1_000_000_000)}B`;
}

/**
 * Formats a number with its noun, such as "1 route" or "212 routes".
 *
 * @param {[string, string]} noun one of them, and several
 */
export function formatNumberOf(count, [one, several]) {
    return `${formatCount(count)} ${count === 1 ? one : several}`;
}

/**
 * Says how long a list is, such as "60 requests", or how far its pages reach if that is less.
 *
 * @param {{total: number, last_page: number, per_page: number}} list
 * @param {[string, string]} noun one of its lines, and several
 */
export function formatLength({ total, last_page: lastPage, per_page: perPage }, noun) {
    const reachable = lastPage * perPage;

    return total > reachable ? `Showing the first ${formatCount(reachable)} of ${formatCount(total)}` : formatNumberOf(total, noun);
}
