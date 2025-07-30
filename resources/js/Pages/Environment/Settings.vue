<template>
    <Layout title="Environment Settings" max-width="max-w-2xl">
        <div class="space-y-6">
            <form @submit.prevent="submit">
                <Card inner-class="p-4 space-y-6" header="Basic Information">
                    <Input
                        type="text"
                        size="sm"
                        v-model="form.name"
                        label="Name"
                        :error="form.errors.name"
                        :disabled="form.processing"
                        required
                    />
                    <Input
                        type="text"
                        size="sm"
                        v-model="form.classification"
                        label="Classification"
                        :error="form.errors.classification"
                        :disabled="form.processing"
                        required
                    />
                    <Input
                        type="url"
                        size="sm"
                        v-model="form.base_url"
                        label="Environment URL"
                        :error="form.errors.base_url"
                        :disabled="form.processing"
                    />
                    <template #footer>
                        <div class="inline-flex w-full justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                :loading="form.processing"
                                :disabled="form.processing"
                            >Update</Button>
                        </div>
                    </template>
                </Card>
            </form>
            <Card inner-class="p-4 space-y-2 text-gray-500" header="Nightwatch Configuration">
                <NightwatchInstallation :token="token" class="pb-3" />
                <NightwatchSampling class="pb-3" />
                <NightwatchAgent />
            </Card>
        </div>
    </Layout>
</template>

<script>
import Layout from '@/Layouts/Web/Layout.vue';
import Card from '@/Components/Card.vue';
import Input from "@/Components/Form/Input.vue";
import {useForm, usePage} from "@inertiajs/vue3";
import Button from "@/Components/Form/Button.vue";
import Code from "@/Components/Code.vue";
import NightwatchInstallation from "@/Dialogs/CreateEnvironment/NightwatchInstallation.vue";
import NightwatchSampling from "@/Dialogs/CreateEnvironment/NightwatchSampling.vue";
import NightwatchAgent from "@/Dialogs/CreateEnvironment/NightwatchAgent.vue";

export default {
    name: "Settings",
    components: {NightwatchAgent, NightwatchSampling, NightwatchInstallation, Code, Button, Input, Layout, Card},
    props: {
        token: String,
    },
    data() {
        return {
            form: useForm({
                name: '',
                classification: '',
                base_url: '',
            })
        }
    },
    mounted() {
        this.form.name = this.environment.name;
        this.form.classification = this.environment.classification;
        this.form.base_url = this.environment.base_url;
    },
    methods: {
        submit() {
            this.form.patch("/environment/" + this.environment.id);
        }
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment
        }
    }
}
</script>
