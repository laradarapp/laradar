import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { chooseTheme, startTheme } from './theme.js';
import { watchColours } from './watchColours.js';

const colours = { light: ' #3b82f6', dark: '#7aa5ff' };
let system;

beforeEach(() => {
    system = Object.assign(new EventTarget(), { matches: false });
    const html = { dataset: {} };
    vi.stubGlobal('document', { documentElement: html });
    vi.stubGlobal('window', { matchMedia: () => system, localStorage: { getItem: () => null, setItem() {}, removeItem() {} } });
    // As the style sheet does: by the attribute.
    vi.stubGlobal('getComputedStyle', ({ dataset }) => ({
        getPropertyValue: (name) => (name === '--chart-bar' ? colours[dataset.theme] : ''),
    }));
    startTheme();
});
afterEach(() => vi.unstubAllGlobals());

it('reads the new colours when the choice or the system changes, until it is stopped', () => {
    const receive = vi.fn();

    const stop = watchColours(['--chart-bar'], receive);
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#3b82f6' });

    chooseTheme('dark');
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#7aa5ff' });

    chooseTheme('system');
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#3b82f6' });

    system.matches = true;
    system.dispatchEvent(new Event('change'));
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#7aa5ff' });
    expect(receive).toHaveBeenCalledTimes(4);

    stop();
    chooseTheme('light');
    expect(receive).toHaveBeenCalledTimes(4);
});
