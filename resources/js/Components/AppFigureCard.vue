<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import AppEventChart from '@/Components/AppEventChart.vue';

const props = defineProps({
    title: { type: String, required: true },
    // { label, value, note (optional), tone: 'warning' or 'error' (optional) }. The first is the large one, and its tone
    // colours the note. Without any, the chart takes the full width.
    figures: { type: Array, default: () => [] },
    // These four are as for AppEventChart.
    chart: { type: Object, required: true },
    width: { type: Number, required: true },
    series: { type: Array, required: true },
    line: { type: Object, default: null },
    // { text, href, noun } of a strip below that says what is wrong, and leads to all of the noun, such as "requests" (optional)
    alert: { type: Object, default: null },
});

const legend = computed(() => (props.line ? [...props.series, props.line] : props.series));
const tones = { warning: 'text-warning-ink', error: 'text-error-ink' };
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-line bg-surface">
        <div class="flex h-11 items-center justify-between gap-4 border-b border-line px-4">
            <h2 class="truncate text-sm font-semibold">{{ title }}</h2>
            <ul class="flex shrink-0 gap-4 text-xs text-ink-muted">
                <li v-for="{ key, label, colour } in legend" :key="key" class="flex items-center gap-1.5">
                    <span class="size-2 rounded-[2px]" :style="{ backgroundColor: `var(${colour})` }" aria-hidden="true" />
                    {{ label }}
                </li>
            </ul>
        </div>
        <div class="flex">
            <div v-if="figures.length > 0" class="flex w-[330px] shrink-0 flex-col justify-between gap-5 border-r border-line p-4">
                <dl>
                    <dt class="text-xs text-ink-muted">{{ figures[0].label }}</dt>
                    <dd class="text-[30px] leading-[34px] font-semibold tracking-[-0.02em] tabular-nums">{{ figures[0].value }}</dd>
                    <dd v-if="figures[0].note" class="text-xs" :class="tones[figures[0].tone] ?? 'text-ink-muted'">
                        {{ figures[0].note }}
                    </dd>
                </dl>
                <dl v-if="figures.length > 1" class="grid grid-cols-2 gap-x-4 gap-y-2.5">
                    <div v-for="figure in figures.slice(1)" :key="figure.label">
                        <dt class="text-xs text-ink-muted">{{ figure.label }}</dt>
                        <dd class="text-[15px] leading-[19px] font-semibold tabular-nums" :class="tones[figure.tone]">
                            {{ figure.value }}
                        </dd>
                        <dd v-if="figure.note" class="text-xs text-ink-muted">{{ figure.note }}</dd>
                    </div>
                </dl>
            </div>
            <div class="min-w-0 flex-1 p-4">
                <AppEventChart :title="title" :chart="chart" :width="width" :series="series" :line="line" />
            </div>
        </div>
        <div v-if="alert" class="flex h-10 items-center justify-between gap-4 border-t border-line bg-error-surface px-4 text-[13px]">
            <p class="flex items-center gap-2">
                <TriangleAlert class="size-[15px] shrink-0 text-error" :stroke-width="1.8" aria-hidden="true" />
                {{ alert.text }}
            </p>
            <Link :href="alert.href" class="font-semibold text-accent-ink hover:underline"
                >View <span class="sr-only">{{ alert.noun }}</span></Link
            >
        </div>
    </section>
</template>
