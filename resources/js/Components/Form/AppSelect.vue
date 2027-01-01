<script setup>
import { useId } from 'vue';
import { ChevronDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });

defineProps({
    label: { type: String, required: true },
    // { value, label }
    options: { type: Array, required: true },
    error: { type: String, default: null },
    // For a table, whose heading says it. The label is still read aloud.
    hideLabel: { type: Boolean, default: false },
});

const model = defineModel({ type: String });
const id = useId();
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" :class="hideLabel ? 'sr-only' : 'text-xs font-medium text-ink-secondary'">{{ label }}</label>
        <div class="relative">
            <select
                :id="id"
                v-model="model"
                v-bind="$attrs"
                class="w-full appearance-none rounded-md border pr-8 text-[13px] text-ink"
                :class="[error ? 'border-error' : 'border-field', hideLabel ? 'h-[30px] bg-surface pl-2.5' : 'h-9 bg-page pl-3']"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? `${id}-error` : undefined"
            >
                <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
            <ChevronDown
                class="pointer-events-none absolute top-1/2 right-2.5 size-3 -translate-y-1/2 text-ink-muted"
                :stroke-width="1.8"
                aria-hidden="true"
            />
        </div>
        <p v-if="error" :id="`${id}-error`" role="alert" class="text-xs text-error-ink">{{ error }}</p>
    </div>
</template>
