<template>
    <div class="inline-flex"
         @mouseenter="showTooltip"
         @mouseleave="hideTooltip"
         ref="triggerRef"
    >
            <slot />

        <Teleport to="body">
            <Transition
                enter-active-class="transition-opacity duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition-opacity duration-200"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isVisible"
                    ref="tooltipRef"
                    @mouseenter="handleTooltipEnter"
                    @mouseleave="handleTooltipLeave"
                    class="fixed z-50 shadow-md px-3 py-1.5 border border-gray-300 text-sm font-medium text-gray-700 bg-white rounded-md"
                    :style="tooltipStyle"
                >
                    {{ text }}
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<script>
export default {
    name: 'Tooltip',
    props: {
        text: {
            type: String,
            required: true
        },
        delay: {
            type: Number,
            default: 0
        },
        position: {
            type: String,
            default: 'right',
            validator: (value) => ['left', 'right', 'top', 'bottom'].includes(value)
        }
    },
    data() {
        return {
            isVisible: false,
            tooltipPosition: { top: 0, left: 0 },
            isHoveringTooltip: false,
            showTimeoutId: null,
            hideTimeoutId: null
        }
    },
    computed: {
        tooltipStyle() {
            return {
                top: `${this.tooltipPosition.top}px`,
                left: `${this.tooltipPosition.left}px`
            }
        }
    },
    methods: {
        async updatePosition() {
            await this.$nextTick()

            if (!this.$refs.triggerRef) return

            const triggerRect = this.$refs.triggerRef.getBoundingClientRect()
            const tooltipWidth = this.$refs.tooltipRef?.offsetWidth || 0
            const tooltipHeight = this.$refs.tooltipRef?.offsetHeight || 0

            let left = 0
            let top = 0

            // Calculate position based on the position prop
            switch (this.position) {
                case 'right':
                    left = triggerRect.right + 4
                    top = triggerRect.top + (triggerRect.height - tooltipHeight) / 2
                    break
                case 'left':
                    left = triggerRect.left - tooltipWidth - 4
                    top = triggerRect.top + (triggerRect.height - tooltipHeight) / 2
                    break
                case 'top':
                    left = triggerRect.left + (triggerRect.width - tooltipWidth) / 2
                    top = triggerRect.top - tooltipHeight - 4
                    break
                case 'bottom':
                    left = triggerRect.left + (triggerRect.width - tooltipWidth) / 2
                    top = triggerRect.bottom + 4
                    break
            }

            // Ensure tooltip stays within viewport
            const maxLeft = window.innerWidth - tooltipWidth - 10
            const maxTop = window.innerHeight - tooltipHeight - 10

            this.tooltipPosition = {
                left: Math.max(10, Math.min(left, maxLeft)),
                top: Math.max(10, Math.min(top, maxTop))
            }
        },

        showTooltip() {
            clearTimeout(this.hideTimeoutId)
            this.showTimeoutId = setTimeout(async () => {
                this.isVisible = true
                await this.updatePosition()
            }, this.delay)
        },

        hideTooltip() {
            clearTimeout(this.showTimeoutId)
            this.hideTimeoutId = setTimeout(() => {
                if (!this.isHoveringTooltip) {
                    this.isVisible = false
                }
            }, 100)
        },

        handleTooltipEnter() {
            this.isHoveringTooltip = true
            clearTimeout(this.hideTimeoutId)
        },

        handleTooltipLeave() {
            this.isHoveringTooltip = false
            this.hideTimeoutId = setTimeout(() => {
                this.isVisible = false
            }, 100)
        }
    },
    beforeUnmount() {
        // Clean up timeouts
        clearTimeout(this.showTimeoutId)
        clearTimeout(this.hideTimeoutId)
    }
}
</script>
