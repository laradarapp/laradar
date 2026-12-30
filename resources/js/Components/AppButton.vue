<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'normal' },
    icon: { type: [Object, Function], default: null },
});

const variants = {
    primary: 'border-accent bg-accent text-on-accent hover:opacity-90',
    secondary: 'border-line bg-surface text-ink not-disabled:hover:bg-sunken',
    danger: 'border-error bg-error text-on-accent hover:opacity-90',
    'danger-outline': 'border-error bg-surface text-error not-disabled:hover:bg-sunken',
};
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href ?? undefined"
        :type="href ? undefined : type"
        class="inline-flex items-center justify-center gap-1.5 rounded-md border px-3 disabled:opacity-60"
        :class="[
            size === 'small' ? 'h-[30px] text-xs font-medium' : 'h-[34px] text-[13px] font-semibold',
            variants[variant],
        ]"
    >
        <component :is="icon" v-if="icon" class="size-3.5" :class="{ 'text-ink-muted': variant === 'secondary' }" aria-hidden="true" />
        <slot />
    </component>
</template>
