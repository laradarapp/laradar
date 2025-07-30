<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-300 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="isOpen" class="fixed inset-0 size-full flex items-center justify-center isolate z-30" data-slot="dialog">
                <div
                    class="fixed inset-0 size-full bg-black/75 z-40"
                    @click="close()"
                ></div>

                <Transition
                    enter-active-class="transition-all duration-300 ease-out"
                    enter-from-class="opacity-0 scale-95 translate-y-4"
                    enter-to-class="opacity-100 scale-100 translate-y-0"
                    leave-active-class="transition-all duration-200 ease-in"
                    leave-from-class="opacity-100 scale-100 translate-y-0"
                    leave-to-class="opacity-0 scale-95 translate-y-4"
                >
                    <Card
                        v-if="isOpen"
                        :inner-class="innerClass"
                        :outer-class="'z-50 w-2xl mx-3 ' + dialogSize"
                        header-class="text-gray-500 text-sm tracking-wide font-semibold uppercase pl-3 pr-2 py-2"
                    >
                        <template #header>
                            <div class="flex flex-row justify-between">
                                <span>{{ title }}</span>
                                <X class="size-5 text-gray-600 cursor-pointer" @click="close()" />
                            </div>
                        </template>
                        <slot />
                        <template v-if="$slots.footer" #footer>
                            <slot name="footer"></slot>
                        </template>
                    </Card>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>

<script>
import Card from "@/Components/Card.vue";
import {X} from 'lucide-vue-next'

export default {
    name: "Modal",
    components: {Card, X},
    props: {
        isOpen: {
            type: Boolean,
            default: false
        },
        close: {
            type: Function,
            required: true
        },
        title: {
            type: String,
            default: ''
        },
        size: {
            type: String,
            default: 'md'
        },
        innerClass: {
            type: String,
            default: 'p-3'
        }
    },
    computed: {
        dialogSize() {
            const sizes = {
                sm: 'max-w-lg',
                md: 'max-w-xl',
                lg: 'max-w-2xl'
            };
            return sizes[this.size] || sizes.md;
        }
    },
    watch: {
        isOpen(newVal) {
            if (newVal) {
                // Prevent body scroll when modal is open
                document.body.style.overflow = 'hidden';
                // Add padding to compensate for scrollbar
                const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
                if (scrollbarWidth > 0) {
                    document.body.style.paddingRight = `${scrollbarWidth}px`;
                }
            } else {
                // Restore body scroll when modal is closed
                document.body.style.overflow = '';
                document.body.style.paddingRight = '';
            }
        }
    },
    unmounted() {
        // Ensure body scroll is restored when component is destroyed
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
    },
    methods: {
        handleEscape(e) {
            if (e.key === 'Escape' && this.isOpen) {
                this.close();
            }
        }
    },
    mounted() {
        document.addEventListener('keydown', this.handleEscape);
    },
    beforeUnmount() {
        document.removeEventListener('keydown', this.handleEscape);
    }
}
</script>
