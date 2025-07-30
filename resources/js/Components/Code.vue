<template>
    <div>
        <div v-if="label" class="flex flex-row justify-between">
            <div
                class="block text-sm font-medium text-gray-700 mb-2"
            >
                {{ label }}
            </div>
            <div v-if="labelLink">
                <a
                    v-if="labelLinkFunction"
                    href="#"
                    class="ml-2 text-primary text-sm pr-1"
                    @click.prevent="$emit('label-link-click')"
                >
                    {{ labelLink }}
                </a>
                <Link
                    v-else
                    :href="labelLinkHref"
                    class="ml-2 text-primary text-sm pr-1"
                >
                    {{ labelLink }}
                </Link>
            </div>
        </div>
        <div class="relative group">
            <div
                class="bg-gray-50 min-h-11 text-black px-2 py-3 pr-12 rounded-md border border-gray-300 font-mono text-sm w-full"
                :class="$props.class"
            >
                <div class="truncate w-full" ref="codeContent"><slot /></div>
            </div>
            <button
                @click.prevent="copyToClipboard"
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
    </div>
</template>

<script>
import { Copy, Check } from 'lucide-vue-next'
import {Link} from "@inertiajs/vue3";

export default {
    name: "Code",
    components: {
        Link,
        Copy,
        Check
    },
    props: {
        class: {
            type: String,
            default: ''
        },
        label: {
            type: String,
            default: null
        },
        labelLink: {
            type: String,
            default: ''
        },
        labelLinkHref: {
            type: String,
            default: ''
        },
        labelLinkFunction: {
            type: Boolean,
            default: false
        },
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
                const element = this.$refs.codeContent;
                const clone = element.cloneNode(true);

                const brElements = clone.getElementsByTagName('br');
                for (let i = brElements.length - 1; i >= 0; i--) {
                    const br = brElements[i];
                    const textNode = document.createTextNode('\n');
                    br.parentNode.replaceChild(textNode, br);
                }

                const text = clone.textContent || clone.innerText;
                await navigator.clipboard.writeText(text);

                this.copied = true;

                if (this.copyTimeout) {
                    clearTimeout(this.copyTimeout);
                }

                this.copyTimeout = setTimeout(() => {
                    this.copied = false;
                }, 3000);
            } catch (err) {
                console.error('Failed to copy text: ', err);
            }
        }
    },
    beforeUnmount() {
        if (this.copyTimeout) {
            clearTimeout(this.copyTimeout);
        }
    }
}
</script>
