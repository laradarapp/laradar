const one = new Intl.NumberFormat('en-GB', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const two = new Intl.NumberFormat('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/**
 * Formats a share such as 0.036 as "3.6%". A small one gets a second decimal, and one that is not zero never reads as zero.
 */
export function formatPercent(share) {
    const percent = share * 100;

    if (percent === 0) {
        return '0%';
    }

    if (percent < 0.005) {
        return '<0.01%';
    }

    return `${percent < 0.095 ? two.format(percent) : one.format(percent)}%`;
}

/**
 * Formats one number as a share of another, which is "0%" when there is nothing to have a share of.
 */
export function formatShare(part, whole) {
    return formatPercent(whole === 0 ? 0 : part / whole);
}
