<script setup>
import logo from '../../images/logo.svg?raw';

defineProps({
    size: { type: String, default: 'small' },
    markOnly: { type: Boolean, default: false },
});
</script>

<template>
    <span class="flex items-center font-semibold" :class="size === 'large' ? 'gap-2.5 text-xl' : 'gap-2 text-[15px]'">
        <span :class="size === 'large' ? 'size-7' : 'size-[22px]'" v-html="logo" />
        <span :class="{ 'sr-only': markOnly }">Laradar</span>
    </span>
</template>
