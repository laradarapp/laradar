<template>
    <div class="min-h-screen">
        <Sidebar :extended-sidebar="extendedSidebar" />
        <div
            class="fixed top-0 bottom-0 right-0 overflow-x-auto overflow-y-auto"
            :class="contentPositionClass"
        >
            <div class="min-w-fit">
                <div class="w-full top-0 sticky h-14 bg-white border-b border-b-gray-300 inline-flex">
                    <div class="mx-auto min-w-2xl w-full px-4 flex flex-row items-center justify-between" :class="maxWidth">
                        <div class="text-xl text-semibold tracking-tight">{{ title }}</div>
                        <slot name="actions" />
                    </div>
                </div>
                <div class="mx-auto min-w-2xl" :class="maxWidth">
                    <div class="p-3" :class="this.class">
                        <slot />
                    </div>
                </div>
            </div>
        </div>
        <Toaster position="bottom-center" />
        <CreateEnvironmentDialog />
        <ConfirmationModal ref="confirmationModal" />
    </div>
</template>

<script>
import Logo from "@/Components/Logo.vue";
import { Container, Cog, ChevronsUpDown, ChevronsRight } from 'lucide-vue-next';
import {Link, usePage} from "@inertiajs/vue3";
import Sidebar from "@/Layouts/Web/Sidebars/Sidebar.vue";
import { Toaster } from 'vue-sonner';
import 'vue-sonner/style.css';
import CreateEnvironmentDialog from "@/Dialogs/CreateEnvironment/CreateEnvironmentDialog.vue";
import ConfirmationModal from "@/Dialogs/ConfirmationModal.vue";
import { setConfirmationModalRef } from '@/composables/useConfirmation';

export default {
    name: "Layout",
    components: {
        ConfirmationModal,
        CreateEnvironmentDialog, Sidebar, Link, Logo, Container, Cog, ChevronsUpDown, ChevronsRight, Toaster},
    props: {
        class: String,
        title: String,
        maxWidth: {
            type: String,
            default: "max-w-7xl",
        },
        extendedSidebar: {
            type: String,
            default: null
        },
    },
    mounted() {
        setConfirmationModalRef(this.$refs.confirmationModal);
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
