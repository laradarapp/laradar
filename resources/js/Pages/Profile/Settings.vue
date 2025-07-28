<template>
    <Layout extended-sidebar="profile" title="Edit Profile" max-width="max-w-2xl">
        <form @submit.prevent="submit">
            <Card2 inner-class="p-4" header="Basic Information">
                <div class="space-y-6">
                    <Input type="text" size="sm" v-model="form.name" :error="form.errors.name" label="Full Name" required />
                    <Input type="email" size="sm" v-model="form.email" :error="form.errors.email" label="Email" required />
                </div>
                <template #footer>
                    <div class="inline-flex w-full justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            :loading="form.processing"
                            :disabled="form.processing"
                            loading-text="Updating..."
                        >Update</Button>
                    </div>
                </template>
            </Card2>
        </form>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import Card2 from "@/Components/Card2.vue";
import {useForm, usePage} from "@inertiajs/vue3";
import Input from "@/Components/Form/Input.vue";
import Button from "@/Components/Form/Button.vue";
import { toast } from 'vue-sonner';

export default {
    name: "Settings",
    components: {Button, Input, Card2, Layout},
    data() {
        return {
            form: useForm({
                name: usePage().props.auth.user.name,
                email: usePage().props.auth.user.email,
            })
        }
    },
    methods: {
        submit() {
            this.form.put("/user/profile-information", {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success("Profile information updated");
                },
                onError: (response) => {
                    this.form.setError({
                        name: response.updateProfileInformation?.name,
                        email: response.updateProfileInformation?.email,
                    });
                }
            });
        }
    },
}
</script>
