<script setup>
import { Head } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import AppToast from '@/Components/AppToast.vue';

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: null },
});
</script>

<template>
    <Head :title="title" />
    <main class="flex flex-col items-center gap-6 pt-[170px]">
        <AppLogo size="large" />

        <div class="flex w-100 flex-col gap-5 rounded-lg border border-line bg-surface p-7">
            <div class="flex flex-col gap-1.5">
                <h1 tabindex="-1" class="text-lg leading-tight font-semibold">{{ title }}</h1>
                <p v-if="description" class="text-[13px] text-ink-muted">{{ description }}</p>
            </div>
            <slot />
        </div>

        <!-- Links that lead elsewhere -->
        <div class="text-[13px] font-medium text-accent-ink"><slot name="below" /></div>
    </main>
    <AppToast />
</template>
