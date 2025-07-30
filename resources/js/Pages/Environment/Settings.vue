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
                    <Code
                        label="Authentication Token"
                        label-link="Regenerate"
                        :label-link-function="true"
                        @label-link-click="confirmRegeneration()"

                    >{{authToken}}</Code>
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
            <Card inner-class="p-4 space-y-2 text-gray-500 text-sm" header="Danger Zone">
                <div class="flex flex-row">
                    <div class="flex-1 flex flex-col">
                        <span class="text-gray-700 font-semibold">Delete Environment</span>
                        <span class="text-gray-500">Delete all data connected to this environment</span>
                    </div>
                    <div>
                        <Button variant="danger" size="sm" @click.prevent="confirmDelete">Delete Environment</Button>
                    </div>
                </div>
            </Card>
        </div>
    </Layout>
</template>

<script>
import Layout from '@/Layouts/Web/Layout.vue';
import Card from '@/Components/Card.vue';
import Input from "@/Components/Form/Input.vue";
import {router, useForm, usePage} from "@inertiajs/vue3";
import Button from "@/Components/Form/Button.vue";
import Code from "@/Components/Code.vue";
import NightwatchInstallation from "@/Dialogs/CreateEnvironment/NightwatchInstallation.vue";
import NightwatchSampling from "@/Dialogs/CreateEnvironment/NightwatchSampling.vue";
import NightwatchAgent from "@/Dialogs/CreateEnvironment/NightwatchAgent.vue";
import Modal from "@/Components/Modal.vue";
import {toast} from "vue-sonner";
import { useConfirmation } from "@/Composables/useConfirmation.js";

export default {
    name: "Settings",
    components: {Modal, NightwatchAgent, NightwatchSampling, NightwatchInstallation, Code, Button, Input, Layout, Card},
    props: {
        token: String,
    },
    data() {
        return {
            form: useForm({
                name: '',
                classification: '',
                base_url: '',
            }),
            authToken: '',
            confirm: null,
        }
    },
    mounted() {
        this.authToken = this.token;
        this.form.name = this.environment.name;
        this.form.classification = this.environment.classification;
        this.form.base_url = this.environment.base_url;

        const { confirm } = useConfirmation();
        this.confirm = confirm;
    },
    methods: {
        submit() {
            this.form.patch("/environment/" + this.environment.id);
        },
        confirmRegeneration() {
            this.confirm(
                "warning",
                "Regenerate Token",
                "Are you sure you want to regenerate the authentication token?",
                "Confirm",
                () => this.regenerateToken()
            );
        },
        confirmDelete() {
            this.confirm(
                "danger",
                "Delete Environment",
                "Are you sure you want to delete this environment?  This action cannot be undone.",
                "Delete Environment",
                () => this.deleteEnvironment()
            );
        },
        deleteEnvironment() {
            axios.delete("/environment/" + this.environment.id)
                .then(() => {
                    toast.success("Environment deleted");
                    router.visit("/");
                })
                .catch(() => {
                    toast.error("Error deleting Environment");
                });
        },
        regenerateToken() {
            axios.delete("/environment/" + this.environment.id + "/settings/token")
                .then((response) => {
                    console.log(response);
                    this.authToken = response.data.token;
                    toast.success("Regenerated Token");
                })
                .catch((error) => {
                    toast.error("Failed to regenerate token");
                    console.log(error);
                });
        }
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment
        }
    }
}
</script>
