<script setup>
defineProps({
    onTopBar: { type: Boolean, default: false },
});
</script>

<template>
    <span
        class="inline-flex h-5 items-center rounded px-2 text-[11px] font-medium"
        :class="onTopBar ? 'bg-topbar-raised text-topbar-accent' : 'bg-nav-active text-accent-ink'"
    >
        <slot />
    </span>
</template>
