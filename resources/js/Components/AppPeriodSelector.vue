<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { changeQuery } from '@/composables/changeQuery.js';
import { periods as names } from '@/composables/periods.js';
import { typed } from '@/composables/useEventQuery.js';

defineProps({
    periods: { type: Array, required: true },
    current: { type: String, required: true },
});

const page = usePage();
</script>

<template>
    <nav class="flex gap-0.5 rounded-[7px] border border-line bg-page p-[3px]" aria-label="Period">
        <Link
            v-for="period in periods"
            :key="period"
            :href="changeQuery(page.url, { ...typed, period, page: null })"
            :aria-current="period === current ? 'true' : undefined"
            :title="`Last ${names[period].name}`"
            class="flex h-[26px] items-center rounded-[5px] px-3 text-xs"
            :class="
                period === current
                    ? 'bg-surface font-semibold text-ink dark:bg-line'
                    : 'font-medium text-ink-muted hover:text-ink'
            "
        >
            {{ period }}
        </Link>
    </nav>
</template>
