<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronsUpDown } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import { useMenu } from '@/composables/useMenu.js';

defineProps({
    // What the button is called where it is read aloud. It must contain the text of the default slot.
    label: { type: String, required: true },
    // { href, label, badge (optional), active }
    items: { type: Array, required: true },
});

const { isOpen, close, toggle } = useMenu();
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="close">
        <button type="button" class="flex items-center gap-2" :aria-expanded="isOpen" :aria-label="label" @click="toggle">
            <slot />
            <ChevronsUpDown class="size-3.5 text-topbar-muted" :stroke-width="1.8" aria-hidden="true" />
        </button>
        <!-- The layout stays when a link opens the next page, so the menu has to close itself. -->
        <div
            v-if="isOpen"
            class="absolute top-full left-0 z-10 mt-2 max-h-96 min-w-60 overflow-y-auto rounded-md border border-line bg-surface py-1 text-[13px] whitespace-nowrap text-ink shadow-lg"
            @click="close"
        >
            <Link
                v-for="item in items"
                :key="item.href"
                :href="item.href"
                :aria-current="item.active ? 'true' : undefined"
                class="flex items-center gap-3 px-3 py-1.5 -outline-offset-2 hover:bg-nav-active"
                :class="{ 'bg-nav-active font-semibold': item.active }"
            >
                {{ item.label }}
                <AppBadge v-if="item.badge">{{ item.badge }}</AppBadge>
            </Link>
            <slot name="footer" />
        </div>
    </div>
</template>
