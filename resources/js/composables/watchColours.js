import { watch } from 'vue';
import { applied } from './theme.js';

/**
 * Reads colours from the CSS variables, now and whenever the page changes between light and dark. For what is drawn
 * by a script, which cannot use the variables.
 *
 * @param {string[]} names such as "--chart-bar"
 * @param {(colours: Record<string, string>) => void} receive
 * @returns {() => void} stops watching
 */
export function watchColours(names, receive) {
    const read = () => {
        const styles = getComputedStyle(document.documentElement);
        receive(Object.fromEntries(names.map((name) => [name, styles.getPropertyValue(name).trim()])));
    };

    read();

    return watch(applied, read, { flush: 'sync' });
}
