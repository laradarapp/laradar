<script setup>
import { LoaderCircle } from '@lucide/vue';
import { useDelayed } from '@/composables/useDelayed.js';

defineProps({
    // for those who cannot see it
    label: { type: String, default: 'Loading' },
});

const isLate = useDelayed(() => true);
</script>

<template>
    <!-- The place of what loads, whose size comes from outside. It is there from the start, and the spinner only after a moment. -->
    <div class="flex items-center justify-center" role="status">
        <template v-if="isLate">
            <LoaderCircle class="size-5 text-ink-muted motion-safe:animate-spin" :stroke-width="1.8" aria-hidden="true" />
            <span class="sr-only">{{ label }}</span>
        </template>
    </div>
</template>
