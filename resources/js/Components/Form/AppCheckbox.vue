<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });

defineProps({
    label: { type: String, required: true },
    description: { type: String, default: null },
    error: { type: String, default: null },
});

const model = defineModel({ type: Boolean });
const id = useId();
</script>

<template>
    <div class="flex items-start gap-2.5">
        <input
            :id="id"
            v-model="model"
            type="checkbox"
            v-bind="$attrs"
            class="mt-px size-4 shrink-0 accent-accent"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="[description && `${id}-description`, error && `${id}-error`].filter(Boolean).join(' ') || undefined"
        />
        <div class="flex min-w-0 flex-col gap-1">
            <label :for="id" class="text-[13px] leading-[18px] font-medium">{{ label }}</label>
            <p v-if="description" :id="`${id}-description`" class="text-xs text-ink-muted">{{ description }}</p>
            <p v-if="error" :id="`${id}-error`" role="alert" class="text-xs text-error-ink">{{ error }}</p>
        </div>
    </div>
</template>
