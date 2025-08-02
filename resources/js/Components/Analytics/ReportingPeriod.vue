<template>
    <div class="bg-gray-50 rounded-md border border-gray-300 flex flex-row p-1 gap-0.5 text-xs text-gray-500 font-semibold leading-tight">
        <div v-for="option in options" class="px-2 py-1 rounded-md cursor-pointer" :class="getClasses(option)" @click="select(option)">
            {{ option }}
        </div>
    </div>
</template>
<script>
import {useForm, usePage} from "@inertiajs/vue3";

export default {
    name: "ReportingPeriod",
    props: {

    },
    data() {
        return {
            options: [ "1H", "24H", "7D", "14D", "30D", "60D" ],
            form: useForm({
                period: '',
            }),
        }
    },
    mounted() {
        this.form.period = this.reportingPeriod;
    },
    methods: {
        select(option) {
            if (this.form.processing) return;
            this.form.period = option;
            this.submit();
        },
        submit() {
            this.form.post('/reporting-period', {
                preserveState: false,
            });
        },
        getClasses(value) {
            if (value === this.form.period) {
                return "bg-primary text-white";
            }

            return "hover:bg-primary/20";

        }
    },
    computed: {
        reportingPeriod() {
            return usePage().props.auth.reportingPeriod;
        }
    }
}
</script>
