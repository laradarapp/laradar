<script setup>
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppLoading from '@/Components/AppLoading.vue';
import { describeFrame } from '@/composables/frames.js';
import { useDelayed } from '@/composables/useDelayed.js';

const props = defineProps({
    // { id, frames } of the open row. undefined while it loads, null when ClickHouse is unavailable
    opened: { type: [Object, null], default: undefined },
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
        <div v-else-if="hasFailed || opened === null" class="flex h-32 flex-col items-center justify-center gap-3" role="alert">
            <p class="text-ink-muted">
                {{
                    hasFailed
                        ? 'The request for this stack trace failed.'
                        : 'Laradar cannot reach its event storage, so there is no stack trace to show. New events are still being accepted.'
                }}
            </p>
            <AppButton variant="secondary" size="small" @click="$emit('retry')">Try again</AppButton>
        </div>
        <AppLoading v-else class="h-32" />
    </div>
</template>
