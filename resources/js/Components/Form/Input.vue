<template>
    <div>
        <div v-if="label" class="flex flex-row justify-between">
            <label
                :for="inputId"
                class="block text-sm font-medium text-gray-700 mb-2"
            >
                {{ label }}
                <span v-if="required" class="text-red-500">*</span>
            </label>
            <div v-if="labelLink">
                <a
                    v-if="labelLinkFunction"
                    href="#"
                    class="ml-2 text-primary text-sm pr-1"
                    @click.prevent="$emit('label-link-click')"
                >
                    {{ labelLink }}
                </a>
                <Link
                    v-else
                    :href="labelLinkHref"
                    class="ml-2 text-primary text-sm pr-1"
                >
                    {{ labelLink }}
                </Link>
            </div>
        </div>

        <div class="relative">
            <div v-if="$slots['icon-left']" class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <slot name="icon-left" />
            </div>

            <input
                :id="inputId"
                :type="currentType"
                :value="modelValue"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :readonly="readonly"
                :class="inputClasses"
                @input="handleInput"
                v-bind="$attrs"
            />

            <div v-if="isPassword" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                <button
                    type="button"
                    tabindex="-1"
                    class="text-gray-500 hover:text-gray-700 focus:outline-none cursor-pointer"
                    @click="togglePasswordVisibility"
                >
                    <component :is="showPassword ? Eye : EyeOff" class="w-5 h-5" />
                </button>
            </div>
            <div v-else-if="copyable" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                <button
                    type="button"
                    tabindex="-1"
                    class="focus:outline-none cursor-pointer"
                    :class="{ 'text-primary hover:text-secondary': copied, 'text-gray-500 hover:text-gray-700': !copied }"
                    @click="copyValue"
                >
                    <component :is="copied ? ClipboardCheck : Clipboard" class="w-5 h-5" />
                </button>
            </div>
            <div v-else-if="$slots['icon-right']" class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                <slot name="icon-right" />
            </div>
        </div>

        <p v-if="hint && !hasError" class="mt-1 text-sm text-gray-500">{{ hint }}</p>
        <p v-if="hasError" class="mt-1 text-sm text-red-600">{{ errorMessage }}</p>
    </div>
</template>

<script>
import { Eye, EyeOff, Clipboard, ClipboardCheck } from 'lucide-vue-next';
import {toast} from "vue-sonner";
import {Link} from "@inertiajs/vue3";

export default {
    name: 'Input',
    inheritAttrs: false,
    components: {
        Link,
        Eye,
        EyeOff,
        Clipboard,
        ClipboardCheck,
    },
    props: {
        modelValue: {
            type: [String, Number],
            default: ''
        },
        type: {
            type: String,
            default: 'text'
        },
        id: {
            type: String,
            default: null
        },
        label: {
            type: String,
            default: null
        },
        placeholder: {
            type: String,
            default: null
        },
        hint: {
            type: String,
            default: null
        },
        error: {
            type: String,
            default: null
        },
        required: {
            type: Boolean,
            default: false
        },
        disabled: {
            type: Boolean,
            default: false
        },
        readonly: {
            type: Boolean,
            default: false
        },
        labelLink: {
            type: String,
            default: ''
        },
        labelLinkHref: {
            type: String,
            default: ''
        },
        labelLinkFunction: {
            type: Boolean,
            default: false
        },
        size: {
            type: String,
            default: 'md',
            validator: (value) => ['sm', 'md', 'lg'].includes(value)
        },
        copyable: {
            type: Boolean,
            default: false,
        }
    },
    emits: ['update:modelValue', 'label-link-click'],
    data() {
        return {
            showPassword: false,
            copied: false,
            Eye,
            EyeOff,
            Clipboard,
            ClipboardCheck
        };
    },
    computed: {
        inputId() {
            return this.id || `input_${Math.random().toString(36).substr(2, 9)}`;
        },
        isPassword() {
            return this.type === 'password';
        },
        currentType() {
            return this.isPassword && this.showPassword ? 'text' : this.type;
        },
        hasError() {
            return !!this.error;
        },
        errorMessage() {
            return this.error;
        },
        inputClasses() {
            const sizeClasses = {
                sm: 'px-3 py-2 text-sm',
                md: 'px-4 py-3',
                lg: 'px-5 py-4 text-lg'
            };

            let classes = [
                'w-full',
                'border',
                'rounded-lg',
                'transition',
                'duration-200',
                'ease-in-out',
                'focus:outline-none',
                'focus:ring-2'
            ];

            if (this.hasError) {
                classes.push('border-red-300', 'focus:ring-red-300', 'focus:border-red-500');
            } else {
                classes.push('border-gray-300', 'focus:ring-primary', 'focus:border-transparent');
            }

            classes.push(sizeClasses[this.size]);

            if (this.disabled) {
                classes.push('bg-gray-100', 'text-gray-500');
            }

            if (this.$slots['icon-left']) {
                classes.push('pl-10');
            }

            if (this.copyable || this.isPassword || this.$slots['icon-right']) {
                classes.push('pr-10');
            }

            return classes.join(' ');
        }
    },
    methods: {
        handleInput(event) {
            this.$emit('update:modelValue', event.target.value);
        },
        togglePasswordVisibility() {
            this.showPassword = !this.showPassword;
        },
        async copyValue() {
            // Don't copy again if we're in the copied state
            if (this.copied) return;

            try {
                await navigator.clipboard.writeText(this.modelValue);
                this.showCopiedFeedback();
            } catch (err) {
                console.error('Failed to copy: ', err);
                toast.error("Failed to copy the value");
            }
        },
        showCopiedFeedback() {
            this.copied = true;
            this.$emit('copied', this.modelValue);

            setTimeout(() => {
                this.copied = false;
            }, 3000); // 5 seconds
        }
    }
}
</script>
