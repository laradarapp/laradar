<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, required: true },
    icon: { type: [Object, Function], required: true },
    active: { type: Boolean, default: false },
});
</script>

<template>
    <Link
        :href="href"
        :aria-current="active ? 'page' : undefined"
        class="flex h-8 shrink-0 items-center gap-2.5 rounded-[7px] px-2 text-[13px] text-ink -outline-offset-2"
        :class="active ? 'bg-nav-active font-semibold' : 'hover:bg-nav-active'"
    >
        <component
            :is="icon"
            class="size-4"
            :class="active ? 'text-accent' : 'text-ink-muted'"
            :stroke-width="1.8"
            aria-hidden="true"
        />
        <slot />
    </Link>
</template>
