<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    // { label, value (undefined while it loads), note (optional), tone: 'warning' or 'error' (optional), the colour of the note,
    //   href: where the value leads to (optional), title: its tooltip, if not the value itself (optional),
    //   hasLongNote: whether the note gives way to the values of a narrow strip (optional, with `isFitted`) }
    figures: { type: Array, required: true },
    // For values of any length, in smaller type: each figure is as wide as what it holds, and they share what is left. Where there
    // is no room for that, the longest are cut, and the short ones stay whole. Otherwise all are equally wide.
    isFitted: { type: Boolean, default: false },
});

const tones = { warning: 'text-warning', error: 'text-error' };
</script>

<template>
    <dl
        class="divide-x divide-line rounded-lg border border-line bg-surface"
        :class="isFitted ? 'grid auto-cols-[minmax(0,auto)] grid-flow-col' : 'flex'"
    >
        <div v-for="figure in figures" :key="figure.label" class="flex h-[102px] min-w-0 flex-1 flex-col gap-1 p-4">
            <dt class="text-xs leading-[1.2] text-ink-muted">{{ figure.label }}</dt>
            <dd v-if="figure.value === undefined" class="my-1 h-[22px] w-30 rounded bg-skeleton motion-safe:animate-pulse">
                <span class="sr-only">Loading</span>
            </dd>
            <dd v-else class="truncate leading-[1.2] font-semibold" :class="isFitted ? 'my-1 text-lg' : 'text-[26px]'" :title="figure.title ?? figure.value">
                <Link v-if="figure.href" :href="figure.href" class="text-accent-ink hover:underline">{{ figure.value }}</Link>
                <template v-else>{{ figure.value }}</template>
            </dd>
            <dd
                v-if="figure.note"
                class="truncate text-xs leading-[1.2]"
                :class="[tones[figure.tone] ?? 'text-ink-muted', { 'max-[1440px]:contain-inline-size': figure.hasLongNote }]"
                :title="figure.note"
            >
                {{ figure.note }}
            </dd>
        </div>
    </dl>
</template>
