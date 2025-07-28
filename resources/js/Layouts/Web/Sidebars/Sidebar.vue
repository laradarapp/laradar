<template>
    <div class="flex fixed left-0 bottom-0 top-0 z-20" :class="primaryClasses">
        <div class="w-14 flex flex-col gap-3 items-center border-r border-r-gray-300 bg-gray-100">
            <div class="h-9 my-2">
                <Logo size="sm" />
            </div>
            <div class="flex-1 flex flex-col gap-2 items-center">
                <Tooltip text="Environments">
                    <Link href="/" class="p-2 hover:bg-gray-200 rounded-md duration-300 transition-all">
                        <Container class="w-5 h-5 text-gray-600" />
                    </Link>
                </Tooltip>
                <Tooltip text="Settings">
                    <div class="p-2 hover:bg-gray-200 rounded-md duration-300 transition-all">
                        <Cog class="w-5 h-5 text-gray-600" />
                    </div>
                </Tooltip>
            </div>
            <div class="pb-2 flex flex-col gap-2">
                <UserDropdown />
            </div>
        </div>
        <template v-if="hasEnvironment">
            <EnvironmentSidebar :environment="getEnvironment" />
        </template>
        <template v-if="this.extendedSidebar === 'profile'">
            <ProfileSidebar />
        </template>
    </div>
</template>

<script>
import {Cog, Container} from "lucide-vue-next";
import Logo from "@/Components/Logo.vue";
import {Link, usePage} from "@inertiajs/vue3";
import EnvironmentSidebar from "@/Layouts/Web/Sidebars/EnvironmentSidebar.vue";
import ProfileSidebar from "@/Layouts/Web/Sidebars/ProfileSidebar.vue";
import Tooltip from "@/Components/Tooltip.vue";
import Dropdown from "@/Components/Dropdown.vue";
import UserDropdown from "@/Layouts/Web/Components/UserDropdown.vue";

export default {
    name: "Sidebar",
    components: {UserDropdown, Dropdown, Tooltip, EnvironmentSidebar, ProfileSidebar, Link, Container, Logo, Cog},
    props: {
        extendedSidebar: {
            type: String,
            default: null
        }
    },
    computed: {
        getEnvironment() {
            return usePage().props.currentEnvironment ?? null
        },
        hasEnvironment() {
            return this.getEnvironment !== null
        },
        primaryClasses() {
            let hasSidebar = this.hasEnvironment || this.extendedSidebar !== null;
            return hasSidebar ? 'w-64 min-w-64' : 'w-14 min-w-14'
        },
    },
};
</script>
