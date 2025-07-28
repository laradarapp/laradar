<template>
    <button
        v-if="!href"
        :type="type"
        :disabled="disabled || loading"
        :class="computedClasses"
        v-bind="$attrs"
    >
        <svg v-if="loading" class="animate-spin -ml-1 mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <template v-if="loading">{{ loadingText }}</template>
        <template v-else>
            <slot name="icon-left" />
            <slot></slot>
            <slot name="icon-right" />
        </template>
    </button>
    <a
        v-else
        :href="href"
        :class="computedClasses"
        v-bind="$attrs"
    >
        <svg v-if="loading" class="animate-spin -ml-1 mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <template v-if="loading && loadingText !== null">{{ loadingText }}</template>
        <template v-else>
            <slot name="icon-left" />
            <slot></slot>
            <slot name="icon-right" />
        </template>
    </a>
</template>

<script>
export default {
    name: 'Button',
    inheritAttrs: false,
    props: {
        variant: {
            type: String,
            default: 'primary',
            validator: (value) => ['primary', 'secondary', 'danger', 'success', 'warning', 'ghost', 'link'].includes(value)
        },
        size: {
            type: String,
            default: 'md',
            validator: (value) => ['sm', 'md', 'lg'].includes(value)
        },
        type: {
            type: String,
            default: 'button'
        },
        disabled: {
            type: Boolean,
            default: false
        },
        loading: {
            type: Boolean,
            default: false
        },
        loadingText: {
            type: String,
            default: 'Loading...'
        },
        fullWidth: {
            type: Boolean,
            default: false
        },
        href: {
            type: String,
            default: null
        }
    },
    computed: {
        computedClasses() {
            const baseClasses = 'inline-flex items-center justify-center font-medium rounded-lg transition duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-offset-2 transform active:scale-98 gap-3';

            const sizeClasses = {
                sm: 'px-3 py-2 text-sm',
                md: 'px-4 py-3 text-base',
                lg: 'px-6 py-4 text-lg'
            };

            const variantClasses = {
                primary: 'bg-primary text-white hover:bg-primary-highlight focus:ring-primary',
                secondary: 'bg-gray-200 text-gray-900 hover:bg-gray-300 focus:ring-gray-500',
                danger: 'bg-red-600 text-white hover:bg-red-700 focus:ring-red-500',
                success: 'bg-green-600 text-white hover:bg-green-700 focus:ring-green-500',
                warning: 'bg-yellow-500 text-white hover:bg-yellow-600 focus:ring-yellow-500',
                ghost: 'bg-transparent text-gray-700 hover:bg-gray-100 focus:ring-gray-500',
                link: 'bg-transparent text-blue-600 hover:text-blue-700 hover:underline focus:ring-blue-500 p-0'
            };

            let classes = [baseClasses];

            // Add size classes except for link variant
            if (this.variant !== 'link') {
                classes.push(sizeClasses[this.size]);
            }

            classes.push(variantClasses[this.variant]);

            if (this.fullWidth) {
                classes.push('w-full');
            }

            if (this.disabled || this.loading) {
                classes.push('opacity-50 cursor-not-allowed');
            } else if (!this.href) {
                classes.push('cursor-pointer');
            }

            // Remove focus ring classes for link variant
            if (this.variant === 'link') {
                classes = classes.map(c => c.replace('focus:ring-2 focus:ring-offset-2', 'focus:ring-0'));
            }

            return classes.join(' ');
        }
    }
}
</script>

<style scoped>
@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.animate-spin {
    animation: spin 1s linear infinite;
}

.active\:scale-98:active {
    transform: scale(0.98);
}
</style>
