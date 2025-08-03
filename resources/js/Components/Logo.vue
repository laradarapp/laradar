<template>
    <div :class="logoClasses" v-bind="$attrs">
        <div :class="`grid grid-cols-2 ${gapClass}`">
            <div :class="`${innerClass} bg-white`"></div>
            <div :class="`${innerClass} bg-secondary`"></div>
            <div :class="`${innerClass} bg-white`"></div>
            <div :class="`${innerClass} bg-secondary`"></div>
            <div :class="`${innerClass} bg-white`"></div>
            <div :class="`${innerClass} bg-white`"></div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'Logo',
    inheritAttrs: false,
    props: {
        size: {
            type: String,
            default: 'md',
            validator: (value) => ['sm', 'md', 'lg'].includes(value)
        },
        class: {
            type: String,
            default: ''
        }
    },
    computed: {
        containerClass() {
            const sizeClasses = {
                sm: 'w-9 h-9 rounded-lg shadow-sm',
                md: 'w-20 h-20 rounded-2xl shadow-lg',
                lg: 'w-42 h-42 rounded-3xl shadow-lg'
            };
            return sizeClasses[this.size] || sizeClasses.md;
        },
        innerClass() {
            const innerSizes = {
                sm: 'w-1.5 h-1.5 rounded-xs',
                md: 'w-3.5 h-3.5 rounded-sm',
                lg: 'w-9 h-9 rounded-lg'
            };
            return innerSizes[this.size] || innerSizes.md;
        },
        gapClass() {
            const gapSizes = {
                sm: 'gap-0.5',
                md: 'gap-1',
                lg: 'gap-2'
            };
            return gapSizes[this.size] || gapSizes.md;
        },
        logoClasses() {
            return `${this.containerClass} ${this.class} bg-primary flex items-center justify-center`;
        }
    }
}
</script>
