<template>
    <Layout extended-sidebar="profile" title="Change Password" max-width="max-w-2xl">
        <form @submit.prevent="submit">
            <Card2 inner-class="p-4" header="Password Information">
                <div class="space-y-6">
                    <Input type="password" size="sm" v-model="form.current_password" :error="form.errors.current_password" label="Current Password" required />
                    <Input type="password" size="sm" v-model="form.password" :error="form.errors.password" label="New Password" required />
                    <Input type="password" size="sm" v-model="form.password_confirmation" :error="form.errors.password_confirmation" label="Confirm New Password" required />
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
import Button from "@/Components/Form/Button.vue";
import Input from "@/Components/Form/Input.vue";
import {useForm} from "@inertiajs/vue3";
import {toast} from 'vue-sonner';

export default {
    name: "Password",
    components: {Input, Button, Card2, Layout},
    data() {
        return {
            form: useForm({
                current_password: "",
                password: "",
                password_confirmation: "",
            })
        }
    },
    methods: {
        submit() {
            this.form.put('/user/password', {
                preserveScroll: true,
                onSuccess: () => {
                    this.form.reset();
                    toast.success("Your password has been updated");
                },
                onError: (response) => {
                    this.form.setError({
                        current_password: response.updatePassword?.current_password,
                        password: response.updatePassword?.password,
                        password_confirmation: response.updatePassword?.password_confirmation,
                    });
                }
            })
        }
    }
}
</script>
