// @vitest-environment mounted
import { h } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import AppButton from './AppButton.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: (props, { slots }) => h('a', props, slots.default()) }));

const click = (button) => {
    const event = { preventDefault: vi.fn() };
    button.props.onClick(event);

    return event.preventDefault;
};

it('does nothing while it is disabled, and keeps the focus', () => {
    const onClick = vi.fn();
    const [button] = mount(AppButton, { type: 'submit', disabled: true, onClick }, () => 'Save').all('button');

    // Which also keeps the form from being sent, by a click or by Enter in one of its fields.
    expect(click(button)).toHaveBeenCalledOnce();
    expect(onClick).not.toHaveBeenCalled();
    expect(button.props).toMatchObject({ type: 'submit', 'aria-disabled': 'true' });
    expect(button.props).not.toHaveProperty('disabled');
});

it('passes a click on otherwise', () => {
    const onClick = vi.fn();
    const [button] = mount(AppButton, { type: 'submit', onClick }, () => 'Save').all('button');

    expect(click(button)).not.toHaveBeenCalled();
    expect(onClick).toHaveBeenCalledOnce();
    expect(button.props['aria-disabled']).toBeUndefined();
});

it.each([[true, false], [false, true]])('leads nowhere as a link that is disabled: %s', (disabled, mayVisit) => {
    const [link] = mount(AppButton, { href: '/teams/1/delete', disabled }, () => 'Delete').all('a');

    expect(link.props.href).toBe('/teams/1/delete');
    expect(link.props.onBefore()).toBe(mayVisit);
    expect(click(link).mock.calls).toHaveLength(disabled ? 1 : 0);
});
