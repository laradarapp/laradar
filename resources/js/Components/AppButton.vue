<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    variant: { type: String, default: 'primary' },
    icon: { type: [Object, Function], default: null },
});
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href ?? undefined"
        :type="href ? undefined : type"
        class="inline-flex h-[34px] items-center justify-center gap-1.5 rounded-md border px-3 text-[13px] font-semibold disabled:opacity-60"
        :class="
            variant === 'primary'
                ? 'border-accent bg-accent text-on-accent hover:opacity-90'
                : 'border-line bg-surface text-ink hover:bg-sunken'
        "
    >
        <component :is="icon" v-if="icon" class="size-3.5" :class="{ 'text-ink-muted': variant !== 'primary' }" aria-hidden="true" />
        <slot />
    </component>
</template>
