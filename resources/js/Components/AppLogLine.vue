<script setup>
import AppLogContext from '@/Components/AppLogContext.vue';
import AppLogLevel from '@/Components/AppLogLevel.vue';
import AppOpenedError from '@/Components/AppOpenedError.vue';
import { formatExactTime } from '@/composables/formatTime.js';
import { useDelayed } from '@/composables/useDelayed.js';

const props = defineProps({
    // { id, line } of the open row, with the line as the page Logs has it, or null for one that is not stored. undefined while it
    // loads, null when ClickHouse is unavailable
    opened: { type: [Object, null], default: undefined },
    // whether the request for it ended without it
    hasFailed: { type: Boolean, default: false },
    // whether it was there before, and is being asked for again
    isOld: { type: Boolean, default: false },
});

defineEmits(['retry']);

const isDimmed = useDelayed(() => props.isOld);
</script>

<template>
    <div class="border-t border-line bg-page text-xs" :class="{ 'is-old': isDimmed }" :inert="isOld">
        <div v-if="opened?.line" class="flex flex-col gap-4 p-4">
            <div class="flex items-center gap-4">
                <AppLogLevel :level="opened.line.level" />
                <time :datetime="opened.line.time" class="font-mono text-ink-muted">{{ formatExactTime(new Date(opened.line.time)) }}</time>
            </div>
            <p class="text-[13px] break-words whitespace-pre-wrap">{{ opened.line.message }}</p>
            <AppLogContext :context="opened.line.context" />
        </div>
        <p v-else-if="opened" class="p-4 text-ink-muted">This log line is not stored any more.</p>
        <AppOpenedError v-else-if="hasFailed || opened === null" noun="log line" :has-failed="hasFailed" @retry="$emit('retry')" />
        <!-- The level and the time, the message, and the context. -->
        <div v-else class="flex h-32 flex-col gap-4 overflow-hidden p-4 motion-safe:animate-pulse" role="status">
            <span class="sr-only">Loading</span>
            <span class="flex h-4 items-center gap-4">
                <span class="h-3 w-14 rounded bg-skeleton" />
                <span class="h-3 w-24 rounded bg-skeleton" />
            </span>
            <span class="flex flex-col gap-1.5">
                <span class="h-3 w-full rounded bg-skeleton" />
                <span class="h-3 w-3/5 rounded bg-skeleton" />
            </span>
            <span class="h-3 w-16 rounded bg-skeleton" />
        </div>
    </div>
</template>
