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
        class="flex h-[30px] items-center gap-2.5 border-l-3 px-3 text-[13px] -outline-offset-2"
        :class="
            active
                ? 'border-accent bg-nav-active font-semibold text-ink'
                : 'border-transparent text-ink-secondary hover:bg-nav-active'
        "
    >
        <component
            :is="icon"
            class="size-[15px]"
            :class="active ? 'text-accent-ink' : 'text-ink-muted'"
            :stroke-width="1.8"
            aria-hidden="true"
        />
        <slot />
    </Link>
</template>
