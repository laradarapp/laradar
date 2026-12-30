import { ref } from 'vue';

/**
 * Copies text to the clipboard. `isCopied` is true for two seconds afterwards.
 *
 * `copy` resolves to false when the browser refuses, as all do without HTTPS. Show the text then, so it can be selected.
 */
export function useCopy() {
    const isCopied = ref(false);

    async function copy(text) {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            return false;
        }

        isCopied.value = true;
        setTimeout(() => (isCopied.value = false), 2_000);

        return true;
    }

    return { isCopied, copy };
}
