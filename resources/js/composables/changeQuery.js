/**
 * Changes parameters in the query string of an address, and keeps all others.
 *
 * @param {string} url without a host, such as "/environments/1/requests?period=7D"
 * @param {Record<string, string|number|null>} changes null or an empty text removes the parameter
 */
export function changeQuery(url, changes) {
    const [path, query] = url.split('?');
    const parameters = new URLSearchParams(query);

    for (const [name, value] of Object.entries(changes)) {
        if (value === null || value === '') {
            parameters.delete(name);
        } else {
            parameters.set(name, value);
        }
    }

    return parameters.size === 0 ? path : `${path}?${parameters}`;
}
