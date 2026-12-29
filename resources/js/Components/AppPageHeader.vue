<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
});
</script>

<template>
    <Head :title="title" />
    <header class="flex items-center justify-between">
        <div class="flex flex-col gap-0.5">
            <h1 class="text-[22px] leading-tight font-semibold">{{ title }}</h1>
            <p v-if="subtitle" class="text-[13px] text-ink-muted">{{ subtitle }}</p>
        </div>
        <slot />
    </header>
</template>
