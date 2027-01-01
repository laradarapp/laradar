import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';

/**
 * Opens and closes a menu. Its template marks the element around both the button and the menu with ref="root", and the button
 * with ref="button". On the first it calls closeWithKey() for Escape, which gives the focus back to the button, and
 * closeWhenLeft() for "focusout". A click outside closes it too.
 */
export function useMenu() {
    const isOpen = ref(false);
    const root = useTemplateRef('root');
    const button = useTemplateRef('button');

    const close = () => (isOpen.value = false);
    const toggle = () => (isOpen.value = !isOpen.value);

    function closeWithKey() {
        if (isOpen.value) {
            close();
            button.value.focus();
        }
    }

    // Without another element the focus is nowhere, as after a click on a text of the menu, or the window has lost it.
    function closeWhenLeft({ relatedTarget }) {
        if (relatedTarget && !root.value.contains(relatedTarget)) {
            close();
        }
    }

    function closeWhenOutside(event) {
        if (!root.value.contains(event.target)) {
            close();
        }
    }

    onMounted(() => document.addEventListener('click', closeWhenOutside));
    onBeforeUnmount(() => document.removeEventListener('click', closeWhenOutside));

    return { isOpen, close, closeWithKey, closeWhenLeft, toggle };
}
