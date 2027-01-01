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
    // A tile on the rail that opens to the right. Otherwise it fills the head of the sidebar and opens below.
    onRail: { type: Boolean, default: false },
});

const { isOpen, close, closeWithKey, closeWhenLeft, toggle } = useMenu();
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="closeWithKey" @focusout="closeWhenLeft">
        <button
            ref="button"
            type="button"
            :class="
                onRail
                    ? 'flex size-9 items-center justify-center rounded-md border border-rail-active text-[13px] font-semibold text-rail-muted hover:text-rail-ink'
                    : 'flex size-full items-center justify-between gap-2 px-3.5 text-left -outline-offset-2'
            "
            :aria-expanded="isOpen"
            :aria-label="label"
            :title="onRail ? label : undefined"
            @click="toggle"
        >
            <slot />
            <ChevronsUpDown v-if="!onRail" class="size-3.5 shrink-0 text-ink-muted" :stroke-width="1.8" aria-hidden="true" />
        </button>
        <!-- The layout stays when a link opens the next page, so the menu has to close itself. -->
        <div
            v-if="isOpen"
            class="absolute z-10 max-h-96 min-w-56 overflow-y-auto rounded-md border border-line bg-surface py-1 text-[13px] whitespace-nowrap text-ink shadow-lg"
            :class="onRail ? 'top-0 left-full ml-4.5' : 'top-full left-2 mt-1'"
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
