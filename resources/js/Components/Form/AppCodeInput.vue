<script setup>
import { onMounted, ref, useAttrs, useId, useTemplateRef } from 'vue';

defineOptions({ inheritAttrs: false });

defineProps({
    error: { type: String, default: null },
});

const LENGTH = 6;

const model = defineModel({ type: String });
const id = useId();
const hasFocus = ref(false);
const attrs = useAttrs();
const input = useTemplateRef('input');

onMounted(() => {
    // Browsers heed the attribute only while they load a page, not when this follows another one, such as the login.
    if ('autofocus' in attrs) {
        input.value.focus();
    }
});

function type(event) {
    const digits = event.target.value.replace(/\D/g, '').slice(0, LENGTH);

    // The input keeps what was typed when the value itself does not change.
    event.target.value = digits;
    model.value = digits;
}
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="sr-only">Six-digit code</label>
        <!-- One real input above six drawn boxes, so that pasting and filling in work. -->
        <div class="relative flex justify-between">
            <span
                v-for="position in LENGTH"
                :key="position"
                class="flex h-13 w-12 items-center justify-center rounded-md border bg-page font-mono text-xl font-medium"
                :class="[
                    error ? 'border-error' : 'border-field',
                    { 'border-accent! ring-1 ring-accent': hasFocus && position === Math.min(model.length + 1, LENGTH) },
                ]"
                aria-hidden="true"
                >{{ model[position - 1] }}</span
            >
            <input
                :id="id"
                ref="input"
                :value="model"
                v-bind="$attrs"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                class="absolute inset-0 w-full cursor-text opacity-0"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? `${id}-error` : undefined"
                @input="type"
                @focus="hasFocus = true"
                @blur="hasFocus = false"
            />
        </div>
        <p v-if="error" :id="`${id}-error`" role="alert" class="text-xs text-error-ink">{{ error }}</p>
    </div>
</template>
