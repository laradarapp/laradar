<script setup>
import { onMounted, useAttrs, useId, useTemplateRef } from 'vue';

defineOptions({ inheritAttrs: false });

defineProps({
    label: { type: String, required: true },
    error: { type: String, default: null },
});

const model = defineModel({ type: String });
const id = useId();
const attrs = useAttrs();
const input = useTemplateRef('input');

onMounted(() => {
    // Browsers heed the attribute only while they load a page, not when this follows another page or step.
    if ('autofocus' in attrs) {
        input.value.focus();
    }
});
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="text-xs font-medium text-ink-secondary">{{ label }}</label>
        <input
            :id="id"
            ref="input"
            v-model="model"
            v-bind="$attrs"
            class="h-9 w-full rounded-md border bg-page px-3 text-[13px] text-ink placeholder:text-ink-faint"
            :class="error ? 'border-error' : 'border-field'"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? `${id}-error` : undefined"
        />
        <p v-if="error" :id="`${id}-error`" role="alert" class="text-xs text-error-ink">{{ error }}</p>
    </div>
</template>
