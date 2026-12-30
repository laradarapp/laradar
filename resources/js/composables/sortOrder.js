/**
 * Whether a click on a column should put the highest first. It reverses the current order; on another column, a number
 * starts with the largest and a text with the start of the alphabet.
 *
 * @param {{sort: string, descending: boolean}} query the current order
 * @param {{key: string, align?: string}} column
 */
export function sortsDescending(query, column) {
    return query.sort === column.key ? !query.descending : column.align === 'right';
}
