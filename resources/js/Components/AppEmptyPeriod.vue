<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { formatAgo, formatMoment } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';
import { firstPages } from '@/composables/useEventQuery.js';

const props = defineProps({
    // what there is none of, such as "requests"
    noun: { type: String, required: true },
    periods: { type: Array, required: true },
    current: { type: String, required: true },
});

const page = usePage();
// { last_event_at }, which arrives after the page. null when nobody knows.
const lastEvent = computed(() => {
    const at = page.props.receiving?.last_event_at;

    if (!at) {
        return null;
    }

    const time = new Date(at);

    return `Laradar last received events from this environment ${formatAgo(time).toLowerCase()}, on ${formatMoment(time)}.`;
});
// the second is for apps that have it as a service of its own
const worker = 'php artisan laradar:watch, or the laradar-watcher service,';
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
            {{ lastEvent }}
            <template v-if="longer">
                Choose a longer period to see earlier {{ noun }}, or check that {{ worker }} is still running on the app host.
            </template>
            <template v-else>Check that {{ worker }} is still running on the app host.</template>
        </p>
        <div class="flex gap-3">
            <AppButton v-if="longer" :href="changeQuery(page.url, { ...firstPages, period: longer })">
                Show the last {{ names[longer].name }}
            </AppButton>
            <AppButton variant="secondary" :href="`/environments/${page.props.environment.uuid}/settings#connect`">
                Setup steps
            </AppButton>
        </div>
    </section>
</template>
