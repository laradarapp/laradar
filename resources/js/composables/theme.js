import { ref } from 'vue';

const KEY = 'laradar-theme';

/** What was chosen: "light", "dark" or "system". */
export const choice = ref('system');

/** What applies: "light" or "dark". It is also on the <html> element, and is there before this changes. */
export const applied = ref('light');

let scheme;

function apply() {
    const theme = choice.value === 'system' ? (scheme.matches ? 'dark' : 'light') : choice.value;

    document.documentElement.dataset.theme = theme;
    applied.value = theme;
}

function storedChoice() {
    try {
        const stored = window.localStorage.getItem(KEY);

        return ['light', 'dark'].includes(stored) ? stored : 'system';
    } catch {
        // The browser refuses storage.
        return 'system';
    }
}

/**
 * Applies the stored choice, and follows the system while that is the choice. The page's own script in app.blade.php has
 * already applied the same, before the first paint. Call this once.
 */
export function startTheme() {
    scheme = window.matchMedia('(prefers-color-scheme: dark)');
    scheme.addEventListener('change', apply);
    choice.value = storedChoice();
    apply();
}

/**
 * Applies a choice and keeps it in the browser.
 *
 * @param {'light'|'dark'|'system'} name
 */
export function chooseTheme(name) {
    choice.value = name;
    apply();

    try {
        if (name === 'system') {
            window.localStorage.removeItem(KEY);
        } else {
            window.localStorage.setItem(KEY, name);
        }
    } catch {
        // Without storage it lasts until the page is loaded again.
    }
}
