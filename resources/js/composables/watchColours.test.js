import { afterEach, expect, it, vi } from 'vitest';
import { watchColours } from './watchColours.js';

afterEach(() => vi.unstubAllGlobals());

it('reads the colours again when the scheme changes, until it is stopped', () => {
    const scheme = new EventTarget();
    let colour = ' #9db4c2';
    vi.stubGlobal('document', {});
    vi.stubGlobal('window', { matchMedia: () => scheme });
    vi.stubGlobal('getComputedStyle', () => ({ getPropertyValue: (name) => (name === '--chart-bar' ? colour : '') }));
    const receive = vi.fn();

    const stop = watchColours(['--chart-bar'], receive);
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#9db4c2' });

    colour = '#3a586b';
    scheme.dispatchEvent(new Event('change'));
    expect(receive).toHaveBeenLastCalledWith({ '--chart-bar': '#3a586b' });

    stop();
    scheme.dispatchEvent(new Event('change'));
    expect(receive).toHaveBeenCalledTimes(2);
});
