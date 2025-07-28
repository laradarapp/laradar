<template>
    <div class="min-h-screen">
        <Sidebar :extended-sidebar="extendedSidebar" />
        <div
            class="fixed top-0 bottom-0 right-0 overflow-x-auto overflow-y-auto z-10"
            :class="contentPositionClass"
        >
            <div class="min-w-fit">
                <div class="mx-auto min-w-2xl max-w-7xl">
                    <div class="p-3" :class="this.class">
                        <slot />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import Logo from "@/Components/Logo.vue";
import { Container, Cog, ChevronsUpDown, ChevronsRight } from 'lucide-vue-next';
import {Link, usePage} from "@inertiajs/vue3";
import Sidebar from "@/Layouts/Web/Sidebars/Sidebar.vue";

export default {
    name: "Layout",
    components: {Sidebar, Link, Logo, Container, Cog, ChevronsUpDown, ChevronsRight},
    props: {
        class: String,
        extendedSidebar: {
            type: String,
            default: null
        }
    },
    computed: {
        getEnvironment() {
            return usePage().props.currentEnvironment ?? null;
        },
        hasEnvironment() {
            return this.getEnvironment !== null;
        },
        contentPositionClass() {
            let hasExtendedSidebar = this.hasEnvironment || this.extendedSidebar !== null;
            return hasExtendedSidebar ? 'left-64' : 'left-14';
        }
    }
}
</script>
