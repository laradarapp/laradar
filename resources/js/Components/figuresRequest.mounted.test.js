// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { http, router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import AppEventPage from './AppEventPage.vue';

// Inertia's own client, with just enough of a browser for it: what is tested is which answers it acts upon.
const { address, browser } = vi.hoisted(() => {
    const address = 'http://laradar.test/environments/1/requests?period=7D';
    const element = () => ({
        style: {},
        querySelectorAll: () => [],
        setAttribute() {},
        addEventListener() {},
        appendChild() {},
        prepend() {},
        showModal() {},
        focus() {},
    });
    const browser = { dialogs: 0, reloads: 0 };

    globalThis.document = Object.assign(new EventTarget(), {
        head: element(),
        body: element(),
        querySelectorAll: () => [],
        getElementById: () => null,
        createElement(name) {
            browser.dialogs += name === 'dialog' ? 1 : 0;

            return element();
        },
    });
    const location = Object.assign(new URL(address), { reload: () => browser.reloads++ });
    const history = {
        state: null,
        replaceState: (state) => (history.state = state),
        pushState: (state) => (history.state = state),
    };
    globalThis.window = Object.assign(new EventTarget(), {
        location,
        history,
        navigator: { userAgent: '' },
        sessionStorage: { getItem: () => null, setItem() {}, removeItem() {}, clear() {} },
        requestAnimationFrame: (callback) => setTimeout(callback),
        setTimeout,
        clearTimeout,
        scrollTo() {},
    });

    return { address, browser };
});

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original()),
    Head: { render: () => null },
    Link: { render: () => null },
    usePage: () => ({ url: '/environments/1/requests?period=7D' }),
}));

const figures = ['summary', 'chart', 'table'];
const page = {
    component: 'Events/Requests',
    url: '/environments/1/requests?period=7D',
    version: 'old',
    props: { period: { value: '7D', width: 21_600, now: 1_798_600_000 } },
};
const broken = { status: 500, headers: {}, data: '<html>Server Error</html>' };
const upgraded = {
    status: 409,
    headers: { 'x-inertia-location': address, 'x-inertia-version': 'new' },
    data: '',
};

let props;
let mounted;
// Answers the requests for the figures.
let answer;

http.setClient({
    request: async ({ url, headers }) => {
        if (headers['X-Inertia-Partial-Data']) {
            return answer();
        }

        return url.includes('/requests')
            ? { status: 200, headers: { 'x-inertia': 'true' }, data: { ...page, deferredProps: { default: figures } } }
            : broken;
    },
});
router.init({
    initialPage: { ...page, component: 'Login', url: '/login' },
    resolveComponent: () => ({}),
    async swapComponent({ page: { component, props: received }, preserveState }) {
        if (preserveState && mounted) {
            Object.assign(props, received);
        } else if (component === page.component) {
            props = reactive({ title: 'Requests', noun: 'requests', source: 'Request', periods: ['7D'], ...received });
            mounted = mount(AppEventPage, props, { default: () => 'the figures' });
        }
    },
});

// Until every promise and timer of the client has run.
async function settle() {
    for (let i = 0; i < 5; i++) {
        await new Promise((resolve) => setTimeout(resolve));
    }
    await nextTick();
}

async function openPage(figuresAnswer) {
    answer = figuresAnswer;
    router.visit(address);
    await settle();
}

const tryAgain = async () => {
    mounted.all('button')[0].props.onClick();
    await settle();
};

beforeEach(async () => {
    await settle();
    Object.assign(browser, { dialogs: 0, reloads: 0 });
});

afterEach(() => mounted.unmount());

it('shows a card, and no window of Inertia, when the figures fail', async () => {
    await openPage(() => broken);
    expect(mounted.text()).toContain('Request data could not be loaded');
    expect(browser.dialogs).toBe(0);

    await tryAgain();
    expect(mounted.text()).toContain('Request data could not be loaded');
    expect(mounted.all('button')[0].props['aria-disabled']).toBeUndefined();
    expect(browser).toEqual({ dialogs: 0, reloads: 0 });
});

it('shows the figures once trying again succeeds', async () => {
    await openPage(() => broken);
    answer = () => ({
        status: 200,
        headers: { 'x-inertia': 'true' },
        data: { ...page, props: { ...page.props, summary: { events: 1 }, chart: {}, table: {} } },
    });
    await tryAgain();

    expect(mounted.text()).toContain('the figures').not.toContain('could not be loaded');
});

it('loads the page again when trying again finds that Laradar was upgraded', async () => {
    await openPage(() => upgraded);
    // Inertia does nothing with that answer to its own request for the figures.
    expect(mounted.text()).toContain('Request data could not be loaded');
    expect(browser.reloads).toBe(0);

    await tryAgain();
    expect(browser.reloads).toBe(1);
});

it.each([
    ['loading', () => new Promise(() => {})],
    ['failed', () => broken],
])('still shows that another visit failed while the figures are %s', async (state, figuresAnswer) => {
    await openPage(figuresAnswer);
    expect(mounted.text().includes('could not be loaded')).toBe(state === 'failed');

    router.visit('/environments/1/queries');
    await settle();
    expect(browser.dialogs).toBe(1);
});
