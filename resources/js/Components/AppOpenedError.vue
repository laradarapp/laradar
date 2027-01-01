<script setup>
import AppButton from '@/Components/AppButton.vue';

defineProps({
    // what an open line shows, such as "stack trace"
    noun: { type: String, required: true },
    // whether the request for it failed. Otherwise ClickHouse is unavailable
    hasFailed: { type: Boolean, required: true },
});

defineEmits(['retry']);
</script>

<template>
    <div class="flex h-32 flex-col items-center justify-center gap-3" role="alert">
        <p class="text-ink-muted">
            {{
                hasFailed
                    ? `The request for this ${noun} failed.`
                    : `Laradar cannot reach its event storage, so there is no ${noun} to show. New events are still being accepted.`
            }}
        </p>
        <AppButton variant="secondary" size="small" @click="$emit('retry')">Try again</AppButton>
    </div>
</template>
