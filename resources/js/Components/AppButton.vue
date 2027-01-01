<script setup>
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'normal' },
    icon: { type: [Object, Function], default: null },
    // It keeps the focus, which the attribute of the same name would take away, and does nothing.
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['click']);

const variants = {
    primary: 'border-accent bg-accent text-on-accent not-aria-disabled:hover:opacity-90',
    secondary: 'border-line bg-surface text-ink not-aria-disabled:hover:bg-sunken',
    danger: 'border-error bg-error text-on-accent not-aria-disabled:hover:opacity-90',
    'danger-outline': 'border-line bg-surface text-error-ink not-aria-disabled:hover:bg-sunken',
};

// Enter in a field of a form arrives here too, as a click on its submit button.
function click(event) {
    if (props.disabled) {
        event.preventDefault();
    } else {
        emit('click', event);
    }
}

// Inertia's link acts on a click before click() sees it.
const mayVisit = () => !props.disabled;
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        v-bind="href ? { href, onBefore: mayVisit } : { type }"
        class="inline-flex items-center justify-center gap-1.5 rounded-md border px-3 aria-disabled:cursor-default aria-disabled:opacity-60"
        :class="[
            size === 'small' ? 'h-[30px] text-xs font-medium' : 'h-[34px] text-[13px] font-semibold',
            variants[variant],
        ]"
        :aria-disabled="disabled ? 'true' : undefined"
        @click="click"
    >
        <component :is="icon" v-if="icon" class="size-3.5" :class="{ 'text-ink-muted': variant === 'secondary' }" aria-hidden="true" />
        <slot />
    </component>
</template>
