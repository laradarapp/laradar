import { beforeEach, expect, it, vi } from 'vitest';
import { startFocus } from './focus.js';

const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({ router: { on: (event, listener) => (listeners[event] = listener) } }));

const element = (name) => ({ name, focus: () => (document.activeElement = elements[name]) });
let elements;

/** Draws a page: new elements, and the focus is lost with what had it before. */
function draw(pathname, { heading = 'heading', hasPeriods = true } = {}) {
    elements = { ...elements, heading: element('heading'), period: hasPeriods ? element('period') : null };
    elements[heading] ??= element(heading);
    window.location.pathname = pathname;

    if (document.activeElement !== elements.menu) {
        document.activeElement = document.body;
    }
}

const visit = (detail = {}) => ({ detail: { visit: { async: false, interrupted: false, ...detail } } });
const focused = () => document.activeElement.name;

beforeEach(async () => {
    vi.stubGlobal('window', { location: { pathname: '' } });
    vi.stubGlobal('document', {
        body: { name: 'body' },
        querySelector: (selector) => (selector === 'h1' ? elements.heading : elements.period),
    });
    document.activeElement = document.body;
    elements = { menu: element('menu'), search: element('search') };
    draw('/requests');
    startFocus();
    await listeners.navigate({ detail: { type: 'initial' } });
});

it('leaves the first page alone', () => {
    expect(focused()).toBe('body');
});

it('goes to the heading of another page, from a link of the navigation too', async () => {
    elements.menu.focus();
    listeners.start(visit());
    draw('/queries');
    await listeners.finish(visit());

    expect(focused()).toBe('heading');
});

it('goes to the chosen period of the same page', async () => {
    listeners.start(visit());
    draw('/requests');
    await listeners.finish(visit());

    expect(focused()).toBe('period');
});

it('goes to the heading of the same page if it has no periods', async () => {
    listeners.start(visit());
    draw('/requests', { hasPeriods: false });
    await listeners.finish(visit());

    expect(focused()).toBe('heading');
});

it('follows the way back', async () => {
    draw('/queries');
    await listeners.navigate({ detail: { type: 'history' } });

    expect(focused()).toBe('heading');
});

it('leaves the focus where it is when the page stays, as for a search', async () => {
    elements.search.focus();
    listeners.start(visit());
    await listeners.finish(visit());
    expect(focused()).toBe('search');

    document.activeElement = document.body;
    listeners.start(visit());
    await listeners.finish(visit());
    expect(focused()).toBe('body');
});

it('leaves the focus in a field that the new page has chosen, and where the user has gone in the meantime', async () => {
    for (const name of ['search', 'menu']) {
        document.activeElement = document.body;
        listeners.start(visit());
        draw('/queries');
        elements[name].focus();
        await listeners.finish(visit());

        expect(focused()).toBe(name);
    }
});

it.each([{ async: true }, { interrupted: true }])('does nothing for a visit that is %j', async (kind) => {
    listeners.start(visit(kind));
    draw('/queries');
    await listeners.finish(visit(kind));

    expect(focused()).toBe('body');
});
