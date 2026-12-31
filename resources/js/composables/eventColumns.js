import { formatCount } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatAgo } from './formatTime.js';

/*
 * Columns that several event tables share. Widths include the space between columns.
 */
const right = { align: 'right', sortable: true };

export const countColumn = (key, label, width) => ({
    ...right,
    key,
    label,
    class: width,
    cell: 'text-ink-secondary',
    format: formatCount,
});

/** The number that a table is about. */
export const mainColumn = (key, label, width) => ({ ...countColumn(key, label, width), cell: 'font-semibold' });

/** A number that is trouble unless it is zero. */
export const troubleColumn = (key, label, width) => ({
    ...countColumn(key, label, width),
    cell: (count) => (count > 0 ? 'font-medium text-error' : 'text-ink-faint'),
});

/** Without anything that was measured, the duration is null. */
export const durationColumn = (key, label, width) => ({
    ...right,
    key,
    label,
    class: width,
    cell: 'text-xs text-ink-muted',
    format: (duration) => (duration === null ? '–' : formatDuration(duration)),
});

/** How long ago something last happened, or null if it never did. */
export const agoColumn = (key, label, width) => ({
    ...right,
    key,
    label,
    class: width,
    cell: 'text-xs text-ink-muted',
    format: (time) => (time === null ? '–' : formatAgo(new Date(time))),
});
