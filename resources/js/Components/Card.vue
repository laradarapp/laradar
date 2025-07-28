<template>
    <div :class="cardClasses" v-bind="$attrs">
        <header v-if="$slots.header || header" class="rounded-t-lg bg-gray-50 px-6 py-3 dark:bg-gray-800 dark:text-gray-200">
            <slot name="header">{{ header }}</slot>
        </header>

        <div :class="innerClass">
            <slot></slot>
        </div>

        <footer v-if="$slots.footer || footer" class="rounded-b-lg bg-gray-50 px-6 py-3 dark:border-gray-800 dark:bg-gray-800 dark:text-gray-200">
            <slot name="footer">{{ footer }}</slot>
        </footer>
    </div>
</template>

<script>
export default {
    name: 'Card',
    inheritAttrs: false,
    props: {
        header: {
            type: String,
            default: null
        },
        footer: {
            type: String,
            default: null
        },
        class: {
            type: String,
            default: ''
        },
        innerClass: {
            type: String,
            default: 'px-6 py-5'
        }
    },
    computed: {
        cardClasses() {
            const baseClasses = 'divide-y divide-gray-200 rounded-lg bg-white shadow-lg shadow-black/5 ring-1 ring-black/8 dark:divide-gray-800 ';
            return `${baseClasses} ${this.class}`;
        }
    }
}
</script>
