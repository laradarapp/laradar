<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { periods as names } from '@/composables/periods.js';

const props = defineProps({
    // what there is none of, such as "requests"
    noun: { type: String, required: true },
    periods: { type: Array, required: true },
    current: { type: String, required: true },
});

const page = usePage();
const longer = computed(() => props.periods[props.periods.indexOf(props.current) + 1] ?? null);
</script>

<template>
    <section class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center">
        <span class="flex size-14 items-center justify-center rounded-full bg-sunken">
            <svg
                class="size-7 text-ink-muted"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="9" />
                <circle cx="12" cy="12" r="4.5" />
                <path d="M12 12 18.4 5.6" />
            </svg>
        </span>
        <h2 class="text-lg font-semibold">No {{ noun }} in the last {{ names[current].name }}</h2>
        <p class="w-130 text-[13px] text-ink-muted">
            <template v-if="longer">
                Choose a longer period to see earlier {{ noun }}, or check that the watcher is still running on the app host.
            </template>
            <template v-else>Check that the watcher is still running on the app host.</template>
        </p>
        <AppButton v-if="longer" :href="changeQuery(page.url, { period: longer, page: null })">
            Show the last {{ names[longer].name }}
        </AppButton>
    </section>
</template>
