<script setup>
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppOpenedError from '@/Components/AppOpenedError.vue';
import { describeFrame } from '@/composables/frames.js';
import { useDelayed } from '@/composables/useDelayed.js';

const props = defineProps({
    // { id, message, frames } of the open row. The message is null if the exception is not stored. undefined while it loads, null when ClickHouse is unavailable
    opened: { type: [Object, null], default: undefined },
    // what the row above has of the message, which shows until the whole of it is there
    message: { type: String, required: true },
    // whether the request for it ended without it
    hasFailed: { type: Boolean, default: false },
    // whether it was there before, and is being asked for again
    isOld: { type: Boolean, default: false },
});

defineEmits(['retry']);

const isDimmed = useDelayed(() => props.isOld);
const frames = computed(() => props.opened?.frames.map(describeFrame));
</script>

<template>
    <div class="border-t border-line bg-page text-xs" :class="{ 'is-old': isDimmed }" :inert="isOld">
        <!-- The row above has only its beginning. -->
        <p v-if="opened?.message" class="border-b border-line p-4 text-[13px] break-words whitespace-pre-wrap">{{ opened.message }}</p>
        <p v-if="frames?.length === 0" class="p-4 text-ink-muted">No stack trace was recorded. An older laradar-beacon does not record any.</p>
        <!-- Fifty frames at most. The whole of it can be reached with the keyboard too. -->
        <ol
            v-else-if="frames"
            class="max-h-[420px] overflow-y-auto py-2"
            tabindex="0"
            aria-label="Stack trace, from where the exception was thrown outwards"
        >
            <!-- Two frames can be equal. -->
            <li
                v-for="(frame, index) in frames"
                :key="index"
                class="flex h-7 items-center gap-4 px-4 font-mono"
                :class="frame.isApp ? 'text-ink' : 'text-ink-muted'"
            >
                <span class="w-6 shrink-0 text-right text-ink-faint tabular-nums" aria-hidden="true">{{ index + 1 }}</span>
                <span class="w-[36%] shrink-0 truncate" :class="{ 'font-semibold': frame.isApp }" :title="frame.whole">{{ frame.name }}</span>
                <span class="min-w-0 flex-1 truncate" :title="frame.place">{{ frame.place }}</span>
                <AppBadge v-if="frame.isApp" class="shrink-0 font-sans">App</AppBadge>
            </li>
        </ol>
        <AppOpenedError v-else-if="hasFailed || opened === null" noun="stack trace" :has-failed="hasFailed" @retry="$emit('retry')" />
        <template v-else>
            <p v-if="message" class="border-b border-line p-4 text-[13px] break-words whitespace-pre-wrap">{{ message }}</p>
            <!-- As high as the list can be, because an exception in Laravel rarely has fewer frames than that. -->
            <div class="h-[420px] overflow-hidden py-2 motion-safe:animate-pulse" role="status">
                <span class="sr-only">Loading</span>
                <span v-for="line in 15" :key="line" class="flex h-7 items-center gap-4 px-4">
                    <span class="h-3 w-6 shrink-0 rounded bg-skeleton" />
                    <span class="h-3 w-[36%] shrink-0 rounded bg-skeleton" />
                    <span class="h-3 w-1/4 rounded bg-skeleton" />
                </span>
            </div>
        </template>
    </div>
</template>
