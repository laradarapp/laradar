<template>
    <div class="bg-gray-50 rounded-lg border border-gray-300 flex flex-row p-1 gap-0.5 text-xs text-gray-500 font-semibold leading-tight uppercase">
        <div v-for="option in options"
             :key="option"
             class="px-2 py-1 rounded-md cursor-pointer"
             :class="getClasses(option)"
             @click="select(option)">
            {{ option }}
        </div>
    </div>
</template>

<script>
import { router } from '@inertiajs/vue3'

export default {
    name: "RequestFilters",
    data() {
        return {
            options: ["all", "2xx", "4xx", "5xx", ">avg"],
            value: "all"
        }
    },
    mounted() {
        const urlParams = new URLSearchParams(window.location.search);
        const filterValue = urlParams.get('filter');

        if (filterValue && this.options.includes(filterValue)) {
            this.value = filterValue;
        } else {
            this.value = "all";
        }
    },
    methods: {
        select(option) {
            this.value = option;
            const url = new URL(window.location.href);
            url.searchParams.set('filter', option);

            router.visit(url.pathname + url.search, {
                preserveState: true,
                preserveScroll: true,
                only: ['requests'],
            });
        },
        getClasses(value) {
            if (value === this.value) {
                return "bg-indigo-500 text-white"
            }
            return "hover:bg-indigo-500/20"
        }
    },
}
</script>
