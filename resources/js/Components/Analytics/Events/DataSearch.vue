<template>
    <form @submit.prevent="search">
        <Input size="sm" v-model="value" :placeholder="placeholder">
            <template #icon-left>
                <Search class="text-gray-500 size-4" />
            </template>
            <template v-if="value !== ''" #icon-right>
                <X class="text-gray-500 size-4 cursor-pointer" @click="clear" />
            </template>
        </Input>
    </form>
</template>

<script>
import { router } from '@inertiajs/vue3'
import Input from "@/Components/Form/Input.vue";
import { Search, X } from 'lucide-vue-next'

export default {
    name: "DataSearch",
    components: {Input, Search, X},
    props: {
        placeholder: String,
        only: {
            type: Array,
            required: true,
        },
    },
    data() {
        return {
            value: ""
        }
    },
    mounted() {
        const urlParams = new URLSearchParams(window.location.search);
        const searchValue = urlParams.get('search');

        if (searchValue) {
            this.value = searchValue;
        } else {
            this.value = '';
        }
    },
    methods: {
        search() {
            const url = new URL(window.location.href);

            if (this.value === '') {
                url.searchParams.delete('search');
            } else {
                url.searchParams.set('search', this.value);
            }

            url.searchParams.delete('page');

            router.visit(url.pathname + url.search, {
                preserveState: true,
                preserveScroll: true,
                only: this.only,
            });
        },
        clear() {
            this.value = '';
            this.search();
        }
    },
}
</script>
