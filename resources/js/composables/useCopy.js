import { ref } from 'vue';

const SHOWN_FOR = 2_000;

/**
 * Copies text to the clipboard. `isCopied` is true for two seconds afterwards, or `isRefused` if it was not.
 *
 * `copy` resolves to false when the browser refuses, as all do without HTTPS. Show the text then, so it can be selected.
 */
export function useCopy() {
    const isCopied = ref(false);
    const isRefused = ref(false);
    let timer;

    function end(isDone) {
        isCopied.value = isDone;
        isRefused.value = !isDone;
        clearTimeout(timer);
        timer = setTimeout(() => {
            isCopied.value = false;
            isRefused.value = false;
        }, SHOWN_FOR);

        return isDone;
    }

    async function copy(text) {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            return end(false);
        }

        return end(true);
    }

    return { isCopied, isRefused, copy };
}
