<template>
    <div
        class="bg-gray-100 rounded-2xl p-1 border border-gray-300"
        :class="outerClass"
    >
        <header
            v-if="$slots.header || header"
            :class="headerClasses"
        >
            <div :class="{'flex flex-row justify-between items-center': $slots.actions}">
                <div :class="{'px-3 py-3': $slots.actions}"><slot name="header">{{ header }}</slot></div>
                <div v-if="$slots.actions" class="pb-1 pr-1"><slot name="actions" /></div>
            </div>

        </header>
        <div v-if="loading" class="bg-white border border-gray-300 rounded-xl overflow-hidden" :class="loadingClass">
            <slot name="loading" />
        </div>
        <div v-else-if="columns" class="flex flex-row gap-1">
            <div
                v-for="i in columns"
                :key="i"
                class="overflow-hidden flex-1"
                :class="[innerClass, {'bg-white border border-gray-300 rounded-xl': hasColumnSlot(i)}]"
            >
                <slot v-if="hasColumnSlot(i)" :name="`column-${i}`" />
                <slot v-else :name="`column-none-${i}`" />
            </div>
        </div>
        <div
            v-else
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
            default: null
        },
        footerClass: {
            type: String,
            default: 'text-gray-500 text-sm tracking-wide font-semibold px-2 py-2'
        },
        innerClass: {
            type: String,
            default: 'p-3'
        },
        columns: {
            type: Number,
            default: null,
        },
        loading: {
            type: Boolean,
            default: false
        },
        loadingClass: {
            type: String,
            default: 'p-3'
        }
    },
    methods: {
        hasColumnSlot(columnNumber) {
            return this.$slots[`column-${columnNumber}`] !== undefined
        }
    },
    computed: {
        headerClasses() {
            let defaultClasses = "text-gray-500 text-sm tracking-wide font-semibold uppercase px-3 py-3";
            if (this.headerClass !== null) return this.headerClass;
            if (!this.$slots.actions) return defaultClasses;

            return "text-gray-500 text-sm tracking-wide font-semibold uppercase";
        }
    }
}
</script>
