<template>
    <Dropdown
        dropdown-classes="bottom-0 left-11"
    >
        <template #trigger="{ isOpen }">
            <div class="border border-gray-400 rounded-lg h-9 w-9 flex items-center justify-center">
                <span>R</span>
            </div>
        </template>
        <template #content>
            <div class="flex flex-col gap-0.5 w-56 text-gray-600 text-sm [&>*:not(:last-child)]:border-b [&>*:not(:last-child)]:border-gray-300">
                <div class="flex flex-row gap-2 items-center min-w-0 p-2">
                    <div class="size-10 text-lg font-medium rounded-md text-white bg-secondary border border-secondary inline-flex items-center justify-center">{{ user.name.charAt(0).toUpperCase() }}</div>
                    <div class="flex-1 flex flex-col min-w-0 leading-tight">
                        <span class="truncate text-base font-semibold">{{ user.name }}</span>
                        <span class="truncate text-gray-400 text-xs">{{ user.email }}</span>
                    </div>
                </div>
                <div class="p-1">
                    <div class="flex gap-3 hover:bg-gray-100 rounded-md p-1.5 items-center cursor-pointer" @click="navigateTo('/profile')">
                        <Cog class="size-5 text-gray-500" />
                        <span>Settings</span>
                    </div>
                </div>
                <div class="p-1">
                    <div class="flex gap-3 hover:bg-gray-100 rounded-md px-2 py-1.5 items-center cursor-pointer" @click="logout">
                        <LogOut class="size-5 text-gray-500" />
                        <span>Logout</span>
                    </div>
                </div>
            </div>
        </template>
    </Dropdown>
</template>

<script>
import Dropdown from "@/Components/Dropdown.vue";
import {router, usePage} from "@inertiajs/vue3";
import { Cog, LogOut } from 'lucide-vue-next';

export default {
    name: "UserDropdown",
    components: {Dropdown, Cog, LogOut},
    methods: {
        logout() {
            router.post("/logout");
        },
        navigateTo(path) {
            router.visit(path, {
                preserveState: false,
                preserveScroll: false
            });
        },
    },
    computed: {
        user() {
            return usePage().props.auth.user;
        }
    }
}
</script>
