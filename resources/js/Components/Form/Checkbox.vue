<template>
    <div class="relative flex items-start">
        <div class="flex items-center h-5 mt-0.5">
            <input
                :id="inputId"
                type="checkbox"
                :checked="modelValue || checked"
                :disabled="disabled"
                :class="checkboxClasses"
                @change="handleChange"
                v-bind="$attrs"
            />
        </div>
        <div v-if="label" class="ml-3">
            <label
                :for="inputId"
                :class="labelClasses"
            >
                {{ label }}
            </label>
            <p v-if="hint" class="text-sm text-gray-500">{{ hint }}</p>
        </div>
    </div>
</template>

<script>
export default {
    name: 'Checkbox',
    inheritAttrs: false,
    props: {
        modelValue: {
            type: Boolean,
            default: undefined
        },
        label: {
            type: String,
            default: null
        },
        hint: {
            type: String,
            default: null
        },
        checked: {
            type: Boolean,
            default: false
        },
        disabled: {
            type: Boolean,
            default: false
        },
        size: {
            type: String,
            default: 'md',
            validator: (value) => ['sm', 'md', 'lg'].includes(value)
        },
        id: {
            type: String,
            default: null
        }
    },
    emits: ['update:modelValue'],
    computed: {
        inputId() {
            return this.id || this.$attrs.id || `checkbox_${Math.random().toString(36).substr(2, 9)}`;
        },
        checkboxClasses() {
            const sizeClasses = {
                sm: 'h-4 w-4',
                md: 'h-5 w-5',
                lg: 'h-6 w-6'
            };

            let classes = [
                'bg-white',
                'border-gray-300',
                'border',
                'rounded',
                'focus:ring-primary',
                'focus:ring-2',
                'transition',
                'duration-150',
                'ease-in-out',
                'appearance-none',
                sizeClasses[this.size]
            ];

            if (this.disabled) {
                classes.push('opacity-50', 'cursor-not-allowed');
            } else {
                classes.push('cursor-pointer');
            }

            return classes.join(' ');
        },
        labelClasses() {
            const labelSizeClasses = {
                sm: 'text-sm',
                md: 'text-base',
                lg: 'text-lg'
            };

            let classes = [
                'font-medium',
                'text-gray-700',
                labelSizeClasses[this.size]
            ];

            if (this.disabled) {
                classes.push('opacity-50');
            } else {
                classes.push('cursor-pointer');
            }

            return classes.join(' ');
        }
    },
    methods: {
        handleChange(event) {
            this.$emit('update:modelValue', event.target.checked);
        }
    }
}
</script>

<style scoped>
/* Custom styles for white background with blue checkmark */
input[type="checkbox"]:checked {
    background-image: url("data:image/svg+xml,%3csvg viewBox='0 0 16 16' fill='%2300bc7d' xmlns='http://www.w3.org/2000/svg'%3e%3cpath d='M12.207 4.793a1 1 0 010 1.414l-5 5a1 1 0 01-1.414 0l-2-2a1 1 0 011.414-1.414L6.5 9.086l4.293-4.293a1 1 0 011.414 0z'/%3e%3c/svg%3e");
    background-color: white !important;
    background-size: 100% 100%;
    background-position: center;
    background-repeat: no-repeat;
}

input[type="checkbox"]:checked:hover {
    background-color: white !important;
}

input[type="checkbox"]:checked:focus {
    background-color: white !important;
}

/* Ensure white background when unchecked */
input[type="checkbox"]:not(:checked) {
    background-color: white;
}
</style>
