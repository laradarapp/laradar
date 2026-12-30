import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';

/**
 * Opens and closes a menu. Its template marks the element around both the button and the menu with ref="root", and calls
 * close() on Escape there. A click outside closes it too.
 */
export function useMenu() {
    const isOpen = ref(false);
    const root = useTemplateRef('root');

    const close = () => (isOpen.value = false);
    const toggle = () => (isOpen.value = !isOpen.value);

    function closeWhenOutside(event) {
        if (!root.value.contains(event.target)) {
            close();
        }
    }

    onMounted(() => document.addEventListener('click', closeWhenOutside));
    onBeforeUnmount(() => document.removeEventListener('click', closeWhenOutside));

    return { isOpen, close, toggle };
}
