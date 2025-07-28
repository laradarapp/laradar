<template>
    <div class="min-h-screen flex items-center justify-center bg-gray-100">
        <div class="flex items-center justify-center p-4">
            <div class="w-full max-w-lg">
                <div class="flex justify-center mb-8">
                    <Logo />
                </div>

                <div class="text-center mb-8">
                    <h1 class="text-4xl font-bold text-gray-900 mb-4">Log in to your account</h1>
                    <p class="text-gray-600 text-lg">Enter your email and password below to login to your account</p>
                </div>

                <Card>
                    <form @submit.prevent="submit" class="space-y-6 m-3">
                        <Input
                            v-model="form.email"
                            type="email"
                            label="Email Address"
                            placeholder=""
                            required
                            :error="form.errors.email"
                        >
                            <template #icon-left>
                                <Mail class="w-5 h-5 text-gray-500" />
                            </template>
                        </Input>

                        <Input
                            v-model="form.password"
                            type="password"
                            label="Password"
                            label-link="Forgot Password?"
                            label-link-href="/login/forgot-password"
                            placeholder=""
                            required
                            :error="form.errors.password"
                        >
                            <template #icon-left>
                                <KeyRound class="w-5 h-5 text-gray-500" />
                            </template>
                        </Input>

                        <Checkbox
                            v-model="form.remember"
                            id="remember_me"
                            label="Remember me"
                            hint="We'll keep you signed in on this device"
                        />

                        <Button
                            type="submit"
                            variant="primary"
                            size="md"
                            full-width
                            :loading="form.processing"
                            :disabled="form.processing"
                        >
                            Sign In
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
                </Card>
            </div>
        </div>
    </div>

</template>

<script>
import { useForm } from '@inertiajs/vue3';
import { Mail, KeyRound } from 'lucide-vue-next';
import Card from '@/Components/Card.vue';
import Input from '@/Components/Form/Input.vue';
import Checkbox from '@/Components/Form/Checkbox.vue';
import Button from '@/Components/Form/Button.vue';
import Logo from '@/Components/Logo.vue';

export default {
    name: 'LoginPage',
    components: {
        Logo,
        Card,
        Input,
        Checkbox,
        Button,
        Mail,
        KeyRound
    },
    data() {
        return {
            form: useForm({
                email: '',
                password: '',
                remember: false
            })
        };
    },
    methods: {
        submit() {
            this.form.post('/login', {
                onSuccess: (response) => {
                    console.log(response);
                },
                onFinish: () => this.form.reset('password')
            });
        }
    }
}
</script>
