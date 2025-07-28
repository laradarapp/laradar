<template>
    <div class="inline-flex">
        <!-- Slot for the trigger element -->
        <div
            @mouseenter="showTooltip"
            @mouseleave="hideTooltip"
            ref="triggerRef"
            class="inline-flex"
        >
            <slot />
        </div>

        <!-- Tooltip -->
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

<script setup>
import { ref, computed, nextTick } from 'vue'

const props = defineProps({
    text: {
        type: String,
        required: true
    },
    delay: {
        type: Number,
        default: 0
    }
})

const isVisible = ref(false)
const triggerRef = ref(null)
const tooltipRef = ref(null)
const tooltipPosition = ref({ top: 0, left: 0 })
const isHoveringTooltip = ref(false)
let showTimeoutId = null
let hideTimeoutId = null

const tooltipStyle = computed(() => ({
    top: `${tooltipPosition.value.top}px`,
    left: `${tooltipPosition.value.left}px`
}))

const updatePosition = async () => {
    await nextTick()

    if (!triggerRef.value) return

    const triggerRect = triggerRef.value.getBoundingClientRect()
    const tooltipWidth = tooltipRef.value?.offsetWidth || 0
    const tooltipHeight = tooltipRef.value?.offsetHeight || 0

    // Position to the right of the trigger with some offset
    const left = triggerRect.right + 4
    const top = triggerRect.top + (triggerRect.height - tooltipHeight) / 2

    // Ensure tooltip stays within viewport
    const maxLeft = window.innerWidth - tooltipWidth - 10
    const maxTop = window.innerHeight - tooltipHeight - 10

    tooltipPosition.value = {
        left: Math.min(left, maxLeft),
        top: Math.max(10, Math.min(top, maxTop))
    }
}

const showTooltip = () => {
    clearTimeout(hideTimeoutId)
    showTimeoutId = setTimeout(async () => {
        isVisible.value = true
        await updatePosition()
    }, props.delay)
}

const hideTooltip = () => {
    clearTimeout(showTimeoutId)
    hideTimeoutId = setTimeout(() => {
        if (!isHoveringTooltip.value) {
            isVisible.value = false
        }
    }, 100)
}

const handleTooltipEnter = () => {
    isHoveringTooltip.value = true
    clearTimeout(hideTimeoutId)
}

const handleTooltipLeave = () => {
    isHoveringTooltip.value = false
    hideTimeoutId = setTimeout(() => {
        isVisible.value = false
    }, 100)
}
</script>
