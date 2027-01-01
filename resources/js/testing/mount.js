import { createRenderer, h } from 'vue';

const node = (type, text = '') => ({ type, text, props: {}, children: [], parent: null });

const host = {
    createElement(type) {
        const element = node(type);
        element.focus = () => (element.isFocused = true);
        element.contains = (other) => other === element || element.children.some((child) => child === other || child.contains?.(other));

        return element;
    },
    createText: (text) => node('#text', text),
    createComment: () => node('#comment'),
    setText: (target, text) => (target.text = text),
    setElementText: (target, text) => (target.children = text === '' ? [] : [{ ...node('#text', text), parent: target }]),
    patchProp: (target, key, _, value) => (target.props[key] = value),
    insert(child, parent, anchor) {
        const siblings = parent.children;
        child.parent?.children.splice(child.parent.children.indexOf(child), 1);
        child.parent = parent;
        siblings.splice(anchor ? siblings.indexOf(anchor) : siblings.length, 0, child);
    },
    // Markup that never changes is inserted as it is, once there is enough of it. Here only its text counts.
    insertStaticContent(content, parent, anchor) {
        const child = node('#static', content.replace(/<[^>]*>/g, ''));
        host.insert(child, parent, anchor);

        return [child, child];
    },
    remove(child) {
        child.parent?.children.splice(child.parent.children.indexOf(child), 1);
        child.parent = null;
    },
    parentNode: (child) => child.parent,
    nextSibling: (child) => child.parent?.children[child.parent.children.indexOf(child) + 1] ?? null,
};
const renderer = createRenderer(host);

/**
 * Mounts a component without a browser, for tests of what happens after the first rendering. renderToString() is
 * simpler for everything else. The test's file must start with "@vitest-environment mounted".
 */
export function mount(component, props, slots) {
    const root = node('root');
    const app = renderer.createApp({ render: () => h(component, props, slots) });
    app.mount(root);

    const all = (from = root) => from.children.flatMap((child) => [child, ...all(child)]);
    const textOf = (from) => from.text + from.children.map(textOf).join('');

    return {
        text: () => textOf(root),
        /** The elements of a type, each with its `props`, listeners included. */
        all: (type) => all().filter((child) => child.type === type),
        /** Every virtual node, for what is not in the output, such as keys. */
        vnodes: () => vnodesOf(app._instance.subTree),
        unmount: () => app.unmount(),
    };
}

function vnodesOf(vnode) {
    if (Array.isArray(vnode)) {
        return vnode.flatMap(vnodesOf);
    }

    if (!vnode || typeof vnode !== 'object') {
        return [];
    }

    return [vnode, ...vnodesOf(vnode.component?.subTree), ...(Array.isArray(vnode.children) ? vnodesOf(vnode.children) : [])];
}
