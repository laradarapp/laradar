<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    // More than five are in smaller type, or a time would be cut off.
    // { label, value (undefined while it loads), note (optional), tone: 'warning' or 'error' (optional), the colour of the note,
    //   href: where the value leads to (optional), title: its tooltip, if not the value itself (optional) }
    figures: { type: Array, required: true },
});

const tones = { warning: 'text-warning', error: 'text-error' };
</script>

<template>
    <dl class="flex divide-x divide-line rounded-lg border border-line bg-surface">
        <div v-for="figure in figures" :key="figure.label" class="flex h-[102px] min-w-0 flex-1 flex-col gap-1 p-4">
            <dt class="text-xs leading-[1.2] text-ink-muted">{{ figure.label }}</dt>
            <dd v-if="figure.value === undefined" class="my-1 h-[22px] w-30 rounded bg-skeleton motion-safe:animate-pulse">
                <span class="sr-only">Loading</span>
            </dd>
            <dd v-else class="truncate leading-[1.2] font-semibold" :class="figures.length > 5 ? 'my-1 text-lg' : 'text-[26px]'" :title="figure.title ?? figure.value">
                <Link v-if="figure.href" :href="figure.href" class="text-accent-ink hover:underline">{{ figure.value }}</Link>
                <template v-else>{{ figure.value }}</template>
            </dd>
            <dd
                v-if="figure.note"
                class="truncate text-xs leading-[1.2]"
                :class="tones[figure.tone] ?? 'text-ink-muted'"
                :title="figure.note"
            >
                {{ figure.note }}
            </dd>
        </div>
    </dl>
</template>
