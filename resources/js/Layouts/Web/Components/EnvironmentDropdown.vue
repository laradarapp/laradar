<template>
    <Dropdown
        dropdown-classes="w-64 top-16 left-2"
        @open="onDropdownOpen"
    >
        <!-- Trigger -->
        <template #trigger="{ isOpen }">
            <div
                class="h-14 px-3 border-b border-b-gray-300 text-sm flex flex-row items-center justify-between min-w-0 hover:bg-gray-50 transition-all duration-300"
            >
                <div>
                    <div>{{ environment.name }}</div>
                    <div class="text-xs text-gray-500">{{ environment.classification }}</div>
                </div>
                <ChevronsUpDown class="size-4" />
            </div>
        </template>

        <!-- Content -->
        <template #content="{ close }">
            <div data-dropdown-content>
                <!-- Search input -->
                <div class="border-b border-gray-200 text-sm">
                    <div class="relative">
                        <Search class="absolute left-3 top-1/2 transform -translate-y-1/2 size-4 text-gray-400" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search environments..."
                            class="w-full pl-10 pr-3 py-2 border-0 rounded-md focus:outline-none focus:ring-0 focus:border-transparent"
                            @click.stop
                        />
                    </div>
                </div>

                <div class="max-h-64 overflow-y-auto">
                    <Link
                        v-for="(env, index) in displayedEnvironments"
                        :key="env.id || index"
                        :href="`/environment/${env.id}/dashboard`"
                        class="block bg-white px-3 py-2 hover:bg-gray-50 cursor-pointer transition-colors duration-150 no-underline text-inherit border-b-1 border-b-gray-200"
                        @click="close"
                    >
                        <div class="text-sm">{{ env.name }}</div>
                        <div class="text-xs text-gray-500">{{ env.classification }}</div>
                    </Link>

                    <div v-if="filteredEnvironments.length === 0" class="px-3 py-4 text-sm text-gray-500 text-center border-b-1 border-b-gray-200">
                        No environments found
                    </div>

                    <Link
                        v-if="filteredEnvironments.length > 5"
                        href="/public"
                        class="block px-3 py-3 text-sm text-primary hover:text-secondary hover:bg-gray-50 cursor-pointer border-b-1 border-b-gray-200 text-center font-medium no-underline"
                        @click="close"
                    >
                        See all Environments ({{ filteredEnvironments.length }})
                    </Link>

                    <div
                        class="px-3 py-2 text-sm text-gray-600 flex flex-row gap-2 items-center hover:bg-gray-50 cursor-pointer"
                        @click="handleNewEnvironment(close)"
                    >
                        <Plus class="size-4" />
                        <span>New Environment</span>
                    </div>
                </div>
            </div>
        </template>
    </Dropdown>
</template>

<script>
import { ChevronsUpDown, Search, Plus } from 'lucide-vue-next';
import { Link } from "@inertiajs/vue3";
import Dropdown from '@/Components/Dropdown.vue';

export default {
    name: 'EnvironmentDropdown',
    components: { Dropdown, Link, ChevronsUpDown, Search, Plus },
    props: {
        environment: Object,
        environments: Array,
    },
    data() {
        return {
            searchQuery: ''
        };
    },
    computed: {
        filteredEnvironments() {
            if (!this.searchQuery) {
                return this.environments || [];
            }
            const query = this.searchQuery.toLowerCase();
            return (this.environments || []).filter(env =>
                env.name.toLowerCase().includes(query) ||
                env.classification.toLowerCase().includes(query)
            );
        },
        displayedEnvironments() {
            return this.filteredEnvironments.slice(0, 5);
        }
    },
    methods: {
        onDropdownOpen() {
            // Reset search when dropdown opens
            this.searchQuery = '';
        },
        handleNewEnvironment(close) {
            // Handle new environment creation
            console.log('Create new environment');
            close(); // Close the dropdown after action
        }
    }
};
</script>

<style scoped>
a.no-underline {
    text-decoration: none;
}
</style>
