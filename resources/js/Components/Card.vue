<template>
    <div
        class="bg-gray-100 rounded-2xl p-1 border border-gray-300"
        :class="outerClass"
    >
        <header
            v-if="$slots.header || header"
            :class="headerClass"
        >
            <slot name="header">{{ header }}</slot>
        </header>
        <div
            class="bg-white border border-gray-300 rounded-xl overflow-hidden"
            :class="innerClass"
        >
            <slot />
        </div>
        <footer
            v-if="$slots.footer || footer"
            :class="footerClass"
        >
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
        outerClass: {
            type: String,
            default: ''
        },
        headerClass: {
            type: String,
            default: 'text-gray-500 text-sm tracking-wide font-semibold uppercase px-3 py-3'
        },
        footerClass: {
            type: String,
            default: 'text-gray-500 text-sm tracking-wide font-semibold px-2 py-2'
        },
        innerClass: {
            type: String,
            default: 'p-3'
        }
    },
}
</script>
