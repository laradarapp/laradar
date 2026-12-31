<script setup>
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
});

// { dot, text } on a page of an environment, once it is known. The layout watches it.
const receiving = inject('receiving', null);
</script>

<template>
    <Head :title="title" />
    <!-- The top bar. First in the layout's <main>, above the banner, and as wide as it is without its padding. -->
    <header
        class="sticky top-0 z-10 order-first -mx-6 mb-2 flex h-14 shrink-0 items-center justify-between gap-4 border-b border-line bg-topbar px-6"
    >
        <div class="flex min-w-0 items-baseline gap-3">
            <h1 class="truncate text-lg font-semibold tracking-[-0.01em]" :title="title">{{ title }}</h1>
            <p v-if="subtitle" class="truncate text-xs text-ink-muted" :title="subtitle">{{ subtitle }}</p>
        </div>
        <div class="flex shrink-0 items-center gap-4">
            <p v-if="receiving" class="flex items-center gap-2 text-xs text-ink-muted">
                <span class="size-1.5 rounded-full" :class="receiving.dot" aria-hidden="true" />
                {{ receiving.text }}
            </p>
            <slot />
        </div>
    </header>
</template>
