<script setup>
defineProps({
    // 'ok', 'warning' or 'error', for a result (optional)
    tone: { type: [String, null], default: null },
});

const tones = { ok: 'bg-ok/12 text-ok-ink', warning: 'bg-warning/14 text-warning-ink', error: 'bg-error/12 text-error-ink' };
</script>

<template>
    <span
        class="inline-flex h-5 items-center rounded px-2 text-[11px] font-medium"
        :class="tones[tone] ?? 'bg-nav-active text-ink-secondary'"
    >
        <slot />
    </span>
</template>
