<template>
    <div class="relative" ref="dropdownRef">
        <!-- Trigger slot - what shows when dropdown is closed -->
        <div @click="toggle" class="cursor-pointer">
            <slot name="trigger" :isOpen="isOpen" />
        </div>

        <!-- Dropdown content with transition -->
        <Transition
            :enter-active-class="transitions.enterActive"
            :enter-from-class="transitions.enterFrom"
            :enter-to-class="transitions.enterTo"
            :leave-active-class="transitions.leaveActive"
            :leave-from-class="transitions.leaveFrom"
            :leave-to-class="transitions.leaveTo"
        >
            <div
                v-if="isOpen"
                :class="[
                    'absolute bg-white border border-gray-300 rounded-lg shadow-lg z-30 overflow-hidden',
                    dropdownClasses,
                    positionClasses
                ]"
                :style="customStyles"
            >
                <slot name="content" :close="close" />
            </div>
        </Transition>
    </div>
</template>

<script>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';

export default {
    name: 'Dropdown',
    props: {
        // Control the open state externally if needed
        modelValue: {
            type: Boolean,
            default: undefined
        },
        // Position of the dropdown
        position: {
            type: String,
            default: '',
            validator: (value) => ['', 'bottom-left', 'bottom-right', 'top-left', 'top-right'].includes(value)
        },
        // Custom classes for the dropdown container
        dropdownClasses: {
            type: String,
            default: ''
        },
        // Custom styles for the dropdown
        customStyles: {
            type: Object,
            default: () => ({})
        },
        // Whether to close on click outside
        closeOnClickOutside: {
            type: Boolean,
            default: true
        },
        // Whether to close when content is clicked
        closeOnContentClick: {
            type: Boolean,
            default: false
        },
        // Custom transition classes
        customTransitions: {
            type: Object,
            default: () => ({})
        }
    },
    emits: ['update:modelValue', 'open', 'close'],
    setup(props, { emit }) {
        const dropdownRef = ref(null);
        const internalOpen = ref(false);

        // Handle v-model or internal state
        const isOpen = computed({
            get: () => props.modelValue !== undefined ? props.modelValue : internalOpen.value,
            set: (value) => {
                if (props.modelValue !== undefined) {
                    emit('update:modelValue', value);
                } else {
                    internalOpen.value = value;
                }
            }
        });

        // Position classes based on prop
        const positionClasses = computed(() => {
            const positions = {
                'bottom-left': 'top-full left-0 mt-2',
                'bottom-right': 'top-full right-0 mt-2',
                'top-left': 'bottom-full left-0 mb-2',
                'top-right': 'bottom-full right-0 mb-2'
            };
            return positions[props.position] || '';
        });

        // Merge default transitions with custom ones
        const transitions = computed(() => ({
            enterActive: props.customTransitions.enterActive || 'transition-opacity duration-200',
            enterFrom: props.customTransitions.enterFrom || 'opacity-0',
            enterTo: props.customTransitions.enterTo || 'opacity-100',
            leaveActive: props.customTransitions.leaveActive || 'transition-opacity duration-200',
            leaveFrom: props.customTransitions.leaveFrom || 'opacity-100',
            leaveTo: props.customTransitions.leaveTo || 'opacity-0',
            ...props.customTransitions
        }));

        const toggle = () => {
            isOpen.value = !isOpen.value;
            if (isOpen.value) {
                emit('open');
            } else {
                emit('close');
            }
        };

        const close = () => {
            isOpen.value = false;
            emit('close');
        };

        const open = () => {
            isOpen.value = true;
            emit('open');
        };

        const handleClickOutside = (event) => {
            if (props.closeOnClickOutside && dropdownRef.value && !dropdownRef.value.contains(event.target)) {
                close();
            }
        };

        const handleContentClick = (event) => {
            if (props.closeOnContentClick) {
                // Give a small delay to allow any click handlers to process
                setTimeout(() => close(), 100);
            }
        };

        onMounted(() => {
            document.addEventListener('click', handleClickOutside);
            if (props.closeOnContentClick && dropdownRef.value) {
                const content = dropdownRef.value.querySelector('[data-dropdown-content]');
                if (content) {
                    content.addEventListener('click', handleContentClick);
                }
            }
        });

        onBeforeUnmount(() => {
            document.removeEventListener('click', handleClickOutside);
            if (props.closeOnContentClick && dropdownRef.value) {
                const content = dropdownRef.value.querySelector('[data-dropdown-content]');
                if (content) {
                    content.removeEventListener('click', handleContentClick);
                }
            }
        });

        return {
            dropdownRef,
            isOpen,
            toggle,
            close,
            open,
            positionClasses,
            transitions
        };
    }
};
</script>
