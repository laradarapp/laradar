<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useMenu } from '@/composables/useMenu.js';

const props = defineProps({
    name: { type: String, required: true },
});

const { isOpen, close, toggle } = useMenu();

const initials = computed(() =>
    props.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => [...word][0].toUpperCase())
        .join(''),
);
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="close">
        <button
            type="button"
            class="flex size-7 items-center justify-center rounded-full bg-topbar-raised text-[11px] font-semibold text-topbar-ink"
            :aria-expanded="isOpen"
            :aria-label="`Account menu for ${name}`"
            @click="toggle"
        >
            {{ initials }}
        </button>
        <div
            v-if="isOpen"
            class="absolute top-full right-0 z-10 mt-2 w-48 rounded-md border border-line bg-surface py-1 text-[13px] text-ink shadow-lg"
        >
            <p class="truncate px-3 py-1.5 text-ink-muted">{{ name }}</p>
            <Link href="/logout" method="post" as="button" class="w-full px-3 py-1.5 text-left hover:bg-nav-active">
                Log out
            </Link>
        </div>
    </div>
</template>
