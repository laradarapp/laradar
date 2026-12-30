/**
 * The environment for tests that mount a component with mount.js. Components are then compiled as for a browser, and not
 * for renderToString(). It adds no document.
 */
export default {
    name: 'mounted',
    viteEnvironment: 'client',
    setup: () => ({ teardown() {} }),
};
