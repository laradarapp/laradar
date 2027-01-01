<script setup>
import { classOfLevel } from '@/composables/logLevels.js';

defineProps({
    // as it was recorded, such as "error"
    level: { type: String, required: true },
});

const dots = { error: 'bg-error', warning: 'bg-warning', info: 'bg-ink-muted' };

const dotOf = (level) => (level.toLowerCase() === 'debug' ? 'bg-ink-faint' : dots[classOfLevel(level)]);
</script>

<template>
    <span class="flex items-center gap-2 text-xs font-medium" :class="classOfLevel(level) === 'info' ? 'text-ink-muted' : 'text-ink'">
        <span class="size-1.5 shrink-0 rounded-full" :class="dotOf(level)" aria-hidden="true" />
        <span class="truncate">{{ level.charAt(0).toUpperCase() + level.slice(1) }}</span>
    </span>
</template>
