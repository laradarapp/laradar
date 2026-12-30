/**
 * Reads colours from the CSS variables, now and whenever the system changes between light and dark. For what is drawn
 * by a script, which cannot use the variables.
 *
 * @param {string[]} names such as "--chart-bar"
 * @param {(colours: Record<string, string>) => void} receive
 * @returns {() => void} stops watching
 */
export function watchColours(names, receive) {
    const scheme = window.matchMedia('(prefers-color-scheme: dark)');
    const read = () => {
        const styles = getComputedStyle(document.documentElement);
        receive(Object.fromEntries(names.map((name) => [name, styles.getPropertyValue(name).trim()])));
    };

    read();
    scheme.addEventListener('change', read);

    return () => scheme.removeEventListener('change', read);
}
