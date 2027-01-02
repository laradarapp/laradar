<script setup>
import { computed } from 'vue';
import { TriangleAlert } from '@lucide/vue';

const props = defineProps({
    behind: { type: [String, null], required: true },
    quarantined: { type: Number, required: true },
    // whether the disk of the spool has too little space for the drainer to go on
    isFull: { type: Boolean, default: false },
    // the tables and views that ClickHouse lacks
    missing: { type: Array, default: () => [] },
    // When alerts were last checked, if that is too long ago for those who rely on them, such as "25 minutes ago" or "never".
    unchecked: { type: [String, null], default: null },
});

const isPipelineFine = computed(() => !props.behind && !props.isFull && props.missing.length === 0 && props.quarantined === 0);

const lacks = computed(() => {
    // Every view is named after the table it reads, with this ending.
    const isView = (name) => name.endsWith('_rollup');
    const kinds = [!props.missing.every(isView) && 'tables', props.missing.some(isView) && 'views'];

    return kinds.filter(Boolean).join(' and ');
});
</script>

<template>
    <div
        role="alert"
        class="flex min-h-11 items-center gap-2.5 rounded-lg border border-line bg-warning-surface px-4 text-[13px] text-ink-secondary"
    >
        <TriangleAlert class="size-4 shrink-0 text-warning" :stroke-width="1.8" aria-hidden="true" />
        <p v-if="behind" class="font-medium text-ink">Stored events are {{ behind }} behind.</p>
        <p v-if="isFull" :class="{ 'font-medium text-ink': !behind }">The disk of the spool is almost full, so no more events are stored.</p>
        <p v-if="missing.length > 0" :class="{ 'font-medium text-ink': !behind && !isFull }">ClickHouse lacks {{ lacks }} that Laradar needs.</p>
        <p v-if="quarantined > 0" :class="{ 'font-medium text-ink': !behind && !isFull && missing.length === 0 }">
            {{ quarantined === 1 ? '1 batch is in quarantine and needs' : `${quarantined} batches are in quarantine and need` }}
            a look.
        </p>
        <p v-if="unchecked" :class="{ 'font-medium text-ink': isPipelineFine }">
            {{ unchecked === 'never' ? 'Alerts have never been checked.' : `Alerts were last checked ${unchecked}.` }}
            Is <code class="font-mono text-xs">laradar:notify</code> running?
        </p>
        <p>Run <code class="font-mono text-xs">php artisan laradar:status</code> on the server for details.</p>
    </div>
</template>
