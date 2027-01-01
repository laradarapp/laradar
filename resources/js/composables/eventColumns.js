import { formatCount } from './formatCount.js';
import { formatDuration } from './formatDuration.js';
import { formatAgo } from './formatTime.js';

/*
 * Columns that several event tables share.
 */
const right = { align: 'right', sortable: true };

export const countColumn = (key, label) => ({
    ...right,
    key,
    label,
    cell: 'text-ink-secondary',
    format: formatCount,
});

/** The number that a table is about. */
export const mainColumn = (key, label) => ({ ...countColumn(key, label), cell: 'font-semibold' });

/** A number that is trouble unless it is zero. */
export const troubleColumn = (key, label) => ({
    ...countColumn(key, label),
    cell: (count) => (count > 0 ? 'font-medium text-error-ink' : 'text-ink-faint'),
});

/** Without anything that was measured, the duration is null. */
export const durationColumn = (key, label) => ({
    ...right,
    key,
    label,
    cell: 'text-xs text-ink-muted',
    format: (duration) => (duration === null ? '–' : formatDuration(duration)),
});

/** How long ago something last happened, or null if it never did. */
export const agoColumn = (key, label) => ({
    ...right,
    key,
    label,
    cell: 'text-xs text-ink-muted',
    format: (time) => (time === null ? '–' : formatAgo(new Date(time))),
});

/**
 * How AppTable lays out columns of which one takes the rest. Numbers are as wide as what they hold. The others get their whole text
 * while there is room. Where there is not, those that can be long give way first, down to 84 pixels, which hold the longest heading
 * that sorts one of them, "Connection", with its chevron. The one that names the row gives way last, as it has at least 28% of the table.
 *
 * The space between columns grows from 12 to 44 pixels, but only once the name has about 430, each long column 200 and every
 * column 62 beside that space: the texts come first.
 *
 * @param {{width?: string, takesRest?: boolean, canBeLong?: boolean}[]} columns
 * @param {boolean} opens whether the button that opens a row comes last
 * @returns {{gridTemplateColumns: string, columnGap: string}|null} null when no column takes the rest
 */
export function gridOf(columns, opens) {
    if (!columns.some(({ takesRest }) => takesRest)) {
        return null;
    }

    const tracks = columns.map(({ width, takesRest, canBeLong }) => {
        if (takesRest) {
            return 'minmax(28%, auto)';
        }

        return width ?? (canBeLong ? 'minmax(84px, max-content)' : 'max-content');
    });
    const texts = 430 + 200 * columns.filter(({ takesRest, canBeLong }) => canBeLong && !takesRest).length;

    return {
        gridTemplateColumns: [...tracks, ...(opens ? ['max-content'] : [])].join(' '),
        columnGap: `clamp(12px, (100% - ${texts}px) / ${columns.length} - 62px, 44px)`,
    };
}
