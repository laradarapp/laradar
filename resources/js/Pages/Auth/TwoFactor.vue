<template>
    <Layout
        title="Log in to your account"
        description="Enter your email and password below to login to your account"
    >
        <Card2 header="Laradar Login Form">
            <form @submit.prevent="submit" class="space-y-6 m-3">
                <Input
                    v-if="!useRecovery"
                    autofocus
                    type="text"
                    v-model="form.code"
                    label="2FA Code"
                    label-link="Use Recovery Code"
                    :label-link-function="true"
                    @label-link-click="switchTypes()"
                    placeholder="000000"
                    maxlength="6"
                    class="font-mono text-center text-lg tracking-widest"
                    :error="form.errors.code"
                    required
                />

                <Input
                    v-if="useRecovery"
                    type="text"
                    v-model="form.recovery_code"
                    label="Recovery Code"
                    label-link="Use 2FA Code"
                    :label-link-function="true"
                    @label-link-click="switchTypes()"
                    class="font-mono text-center text-lg tracking-widest"
                    :error="form.errors.recovery"
                    required
                />

                <Button
                    type="submit"
                    variant="primary"
                    size="md"
                    full-width
                    :loading="form.processing"
                    :disabled="form.processing"
                >
                    Log In
                </Button>
            </form>

            <template #footer>
                <div class="text-center text-gray-500 text-sm leading-relaxed">
                    <p>
                        <a href="https://laradar.dev" class="text-primary font-semibold hover:text-secondary cursor-pointer">Laradar</a>,
                        a Laravel observability solution by
                        <a href="https://lumosolutions.org" class="text-primary font-semibold hover:text-secondary cursor-pointer">LumoSolutions</a>
                    </p>
                    <p>
                        Contribute to this project via
                        <a href="https://github.com/LumoSolutions" class="text-primary font-semibold hover:text-secondary cursor-pointer">GitHub</a>
                    </p>
                </div>
            </template>
        </Card2>
    </Layout>
</template>

<script>
import Checkbox from "@/Components/Form/Checkbox.vue";
import Card2 from "@/Components/Card2.vue";
import Layout from "@/Layouts/Auth/Layout.vue";
import {RotateCcwKey} from "lucide-vue-next";
import Button from "@/Components/Form/Button.vue";
import Input from "@/Components/Form/Input.vue";
import {useForm} from "@inertiajs/vue3";

export default {
    name: "TwoFactor",
    components: {Input, Button, RotateCcwKey, Layout, Card2, Checkbox},
    data() {
        return {
            useRecovery: false,
            form: useForm({
                code: '',
                recovery_code: '',
            }),
        }
    },
    methods: {
        switchTypes() {
            this.useRecovery = !this.useRecovery;
        },
        submit() {
            this.form.post("/two-factor-challenge", {
                onError: (error) => {
                    console.log(error);
                }
            })
        },
    },
}
</script>
