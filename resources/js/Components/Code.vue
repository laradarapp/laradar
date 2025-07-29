<template>
    <div class="relative group">
        <div
            class="bg-gray-50 text-black px-2 py-3 rounded-md border border-gray-300 font-mono text-sm overflow-hidden"
            :class="$props.class"
            ref="codeContent"
        >
            <slot />
        </div>
        <button
            @click="copyToClipboard"
            class="absolute top-2 right-2 p-1.5 rounded-md bg-white border border-gray-200 transition-opacity duration-200 hover:bg-gray-100"
        >
            <Transition
                mode="out-in"
                enter-active-class="transition-all duration-200"
                enter-from-class="opacity-0 scale-50"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition-all duration-200"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-50"
            >
                <Check v-if="copied" class="h-4 w-4 text-green-600" />
                <Copy v-else class="h-4 w-4 text-gray-600" />
            </Transition>
        </button>
    </div>
</template>

<script>
import { Copy, Check } from 'lucide-vue-next'

export default {
    name: "Code",
    components: {
        Copy,
        Check
    },
    props: {
        class: {
            type: String,
            default: ''
        }
    },
    data() {
        return {
            copied: false,
            copyTimeout: null
        }
    },
    methods: {
        async copyToClipboard() {
            try {
                // Get the HTML content and convert <br> tags to newlines
                const element = this.$refs.codeContent;

                // Clone the element to avoid modifying the original
                const clone = element.cloneNode(true);

                // Replace all <br> elements with newline characters
                const brElements = clone.getElementsByTagName('br');
                for (let i = brElements.length - 1; i >= 0; i--) {
                    const br = brElements[i];
                    const textNode = document.createTextNode('\n');
                    br.parentNode.replaceChild(textNode, br);
                }

                // Get the text content with preserved newlines
                const text = clone.textContent || clone.innerText;

                // Copy to clipboard
                await navigator.clipboard.writeText(text);

                // Show success state
                this.copied = true;

                // Clear any existing timeout
                if (this.copyTimeout) {
                    clearTimeout(this.copyTimeout);
                }

                // Reset after 3 seconds
                this.copyTimeout = setTimeout(() => {
                    this.copied = false;
                }, 3000);
            } catch (err) {
                console.error('Failed to copy text: ', err);
            }
        }
    },
    beforeUnmount() {
        // Clean up timeout if component is destroyed
        if (this.copyTimeout) {
            clearTimeout(this.copyTimeout);
        }
    }
}
</script>
