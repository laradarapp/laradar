<script setup>
import { TriangleAlert } from '@lucide/vue';

defineProps({
    behind: { type: [String, null], required: true },
    quarantined: { type: Number, required: true },
    // the tables and views that ClickHouse lacks
    missing: { type: Array, default: () => [] },
});
</script>

<template>
    <div
        role="alert"
        class="flex min-h-11 items-center gap-2.5 rounded-lg border border-line bg-warning-surface px-4 text-[13px] text-ink-secondary"
    >
        <TriangleAlert class="size-4 shrink-0 text-warning" :stroke-width="1.8" aria-hidden="true" />
        <p v-if="behind" class="font-medium text-ink">Stored events are {{ behind }} behind.</p>
        <p v-if="missing.length > 0" :class="{ 'font-medium text-ink': !behind }">ClickHouse lacks tables that Laradar needs.</p>
        <p v-if="quarantined > 0" :class="{ 'font-medium text-ink': !behind && missing.length === 0 }">
            {{ quarantined === 1 ? '1 batch is in quarantine and needs' : `${quarantined} batches are in quarantine and need` }}
            a look.
        </p>
        <p>Run <code class="font-mono text-xs">php artisan laradar:status</code> on the server for details.</p>
    </div>
</template>
