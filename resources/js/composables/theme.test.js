import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { applied, choice, chooseTheme, startTheme } from './theme.js';

const template = readFileSync(new URL('../../views/app.blade.php', import.meta.url), 'utf8');
const inlineScript = template.match(/<script>([\s\S]*?)<\/script>/)[1];

let html;
let stored;
let system;

/** A browser with a stored choice, or null, whose system is dark or light. */
function open(choice, isDark, refusesStorage = false) {
    html = { dataset: {} };
    stored = choice === null ? {} : { 'laradar-theme': choice };
    system = Object.assign(new EventTarget(), { matches: isDark });
    vi.stubGlobal('document', { documentElement: html });
    vi.stubGlobal('window', {
        matchMedia: (query) => (query === '(prefers-color-scheme: dark)' ? system : null),
        get localStorage() {
            if (refusesStorage) {
                throw new Error('Refused.');
            }

            return {
                getItem: (key) => stored[key] ?? null,
                setItem: (key, value) => (stored[key] = value),
                removeItem: (key) => delete stored[key],
            };
        },
    });
}

function changeSystem(isDark) {
    system.matches = isDark;
    system.dispatchEvent(new Event('change'));
}

afterEach(() => vi.unstubAllGlobals());

describe.each([
    ['the script of the page', () => new Function(inlineScript)()],
    ['startTheme()', startTheme],
])('%s', (_, start) => {
    it.each([
        ['light', true, 'light'],
        ['light', false, 'light'],
        ['dark', true, 'dark'],
        ['dark', false, 'dark'],
        [null, true, 'dark'],
        [null, false, 'light'],
        ['system', true, 'dark'],
        ['purple', false, 'light'],
        ['', true, 'dark'],
    ])('applies the stored choice %j on a system that is dark: %j', (stored, isDark, expected) => {
        open(stored, isDark);
        start();

        expect(html.dataset.theme).toBe(expected);
    });

    it('follows the system when the browser refuses storage', () => {
        open('light', true, true);
        start();

        expect(html.dataset.theme).toBe('dark');
    });
});

it('applies and stores a choice, and forgets it for the system', () => {
    open(null, false);
    startTheme();
    expect([choice.value, applied.value]).toEqual(['system', 'light']);

    chooseTheme('dark');
    expect([choice.value, applied.value, html.dataset.theme, stored]).toEqual(['dark', 'dark', 'dark', { 'laradar-theme': 'dark' }]);

    chooseTheme('light');
    expect([choice.value, applied.value, html.dataset.theme, stored]).toEqual(['light', 'light', 'light', { 'laradar-theme': 'light' }]);

    chooseTheme('system');
    expect([choice.value, applied.value, html.dataset.theme, stored]).toEqual(['system', 'light', 'light', {}]);
});

it('counts an unknown stored value as the system', () => {
    open('purple', true);
    startTheme();

    expect([choice.value, applied.value]).toEqual(['system', 'dark']);
});

it('still applies a choice when the browser refuses storage', () => {
    open(null, false, true);
    startTheme();
    chooseTheme('dark');

    expect([choice.value, html.dataset.theme]).toEqual(['dark', 'dark']);
});

it('follows a change of the system only while that is the choice', () => {
    open(null, false);
    startTheme();
    changeSystem(true);
    expect([applied.value, html.dataset.theme]).toEqual(['dark', 'dark']);

    chooseTheme('light');
    changeSystem(false);
    changeSystem(true);
    expect([applied.value, html.dataset.theme]).toEqual(['light', 'light']);
});
