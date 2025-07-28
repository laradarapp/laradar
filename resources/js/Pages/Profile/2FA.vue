<template>
    <Layout extended-sidebar="profile" title="Two-Factor Authentication" max-width="max-w-2xl">
        <Card2 header="2FA Status">
            <template #header>
                <div class="flex flex-row justify-between items-center">
                    <span>2FA Status</span>
                    <div :class="[
                        'px-3 py-1 rounded-full text-sm font-medium flex items-center space-x-2 border border-gray-300',
                        isConfirmed
                            ? 'bg-green-100 text-green-700'
                            : 'bg-white text-red-600'
                    ]">
                        <div :class="[
                            'w-2 h-2 rounded-full',
                            isConfirmed ? 'bg-green-500' : 'bg-red-400'
                        ]"></div>
                        <span class="text-xs">{{ isConfirmed ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                </div>
            </template>
            <div class="space-y-3">
                <!-- Description -->
                <p class="text-gray-600">
                    Two-factor authentication adds an extra layer of security by requiring a verification code from your
                    phone in addition to your password.
                </p>

                <!-- Current Status -->
                <div :class="[
                    'flex items-center space-x-3 p-4 rounded-lg border border-gray-300',
                    isConfirmed
                        ? 'bg-green-50 text-green-700'
                        : 'bg-amber-50 text-amber-700'
                    ]">
                    <component
                        :is="isConfirmed ? ShieldCheck : AlertCircle"
                        class="w-5 h-5 flex-shrink-0"
                    />
                    <p class="text-sm">
                        {{
                            isConfirmed
                                ? 'Your account is protected with two-factor authentication.'
                                : 'Enable two-factor authentication to better protect your account.'
                        }}
                    </p>
                </div>
                <div>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click.prevent="getRecoveryCodes"
                        :disabled="processing"
                    >Manage Recovery Codes</Button>
                </div>
            </div>
            <template #footer>
                <template v-if="!isConfirmed">
                    <div class="inline-flex w-full justify-end">
                        <Button
                            type="button"
                            size="sm"
                            @click.prevent="enable"
                            :disabled="enableForm.processing"
                            :loading="enableForm.processing"
                            loading-text="Enabling..."
                        >Enable</Button>
                    </div>
                </template>
                <template v-if="isConfirmed">
                    <div class="inline-flex w-full justify-end">
                        <Button
                            type="button"
                            variant="danger"
                            size="sm"
                            @click.prevent="disable"
                            :disabled="disableForm.processing"
                            :loading="disableForm.processing"
                            loading-text="Disabling..."
                        >Disable</Button>
                    </div>
                </template>
            </template>
        </Card2>
    </Layout>
    <Modal :is-open="enabling" :close="() => enabling = false" title="Enable 2FA">
        <div class="space-y-6 py-4 pr-4">
            <Step
                step="1"
                title="Scan the QR code or enter the setup key"
                description="Use any authenticator app on your mobile device to scan the QR code, or enter the provided Setup Key for manual configuration."
            >
                <div
                    class="w-full inline-flex justify-center p-4 border border-gray-300 rounded-lg bg-gray-50"
                    v-html="qrCode"
                />
                <Input disabled v-model="qrCodeUrl" :copyable="true" />
            </Step>

            <Step
                step="2"
                title="Enter 6-digit 2FA token"
                description="Please enter the 6-digit Two-Factor Authentication (2FA) code that your authentication app provides in order to confirm the process has been completed successfully."
            >
                <Input
                    type="text"
                    v-model="pinValue"
                    placeholder="000000"
                    maxlength="6"
                    class="font-mono text-center text-lg tracking-widest"
                    :error="pinError"
                />
                <Button type="button" @click.prevent="confirm">Confirm</Button>
            </Step>
        </div>
    </Modal>
    <Modal size="sm" :is-open="showRecoveryCodes" :close="() => showRecoveryCodes = false" title="Account recovery codes">
        <div class="space-y-6">
            <p class="text-gray-500 tracking-tight">Store your recovery codes in a safe place. They can be used to recover access to your account if your two-factor authentication app is lost.</p>
            <div>
                <div class="flex flex-col items-center justify-center p-4 border border-gray-300 border-b-0 rounded-t-lg bg-gray-50">
                    <p class="font-mono" v-for="(code, index) in recoveryCodes" :key="index">{{ code }}</p>
                </div>
                <div class="flex text-sm flex-row gap-1.5 justify-evenly rounded-b-lg border border-gray-300 p-1">
                    <Button class="flex-1" variant="ghost" @click="copyCodes" :disabled="processing"> <ClipboardCopy class="size-5" /> Copy</Button>
                    <Button class="flex-1" variant="ghost" @click="downloadCodes" :disabled="processing"> <Download class="size-5" /> Download</Button>
                    <Button class="flex-1" variant="ghost" @click="refreshCodes" :disabled="processing"> <RefreshCw class="size-5" /> Refresh</Button>
                </div>
            </div>
            <Button type="button" @click.prevent="showRecoveryCodes = false" full-width>Close</Button>
        </div>
    </Modal>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import Card2 from "@/Components/Card2.vue";
import {useForm, usePage} from "@inertiajs/vue3";
import Button from "@/Components/Form/Button.vue";
import Input from "@/Components/Form/Input.vue";
import Modal from "@/Components/Modal.vue";
import Step from "@/Components/Form/Step.vue";
import {toast} from 'vue-sonner';
import { ShieldCheck, AlertCircle, ClipboardCopy, Download, RefreshCw } from 'lucide-vue-next'

export default {
    name: "2FA",
    components: {Step, Input, Button, Card2, Layout, Modal, ShieldCheck, AlertCircle, ClipboardCopy, Download, RefreshCw},
    props: {
        confirmed: Boolean,
    },
    data() {
        return {
            pinValue: '',
            pinError: null,
            isConfirmed: false,
            enabling: false,
            qrCode: null,
            qrCodeUrl: null,
            showRecoveryCodes: false,
            recoveryCodes: null,
            enableForm: useForm({}),
            disableForm: useForm({}),
            processing: false,
            ShieldCheck,
            AlertCircle,
        }
    },
    mounted() {
        this.isConfirmed = this.confirmed;
    },
    methods: {
        async retrieveRecoveryCodes() {
            const response = await axios.get("/user/two-factor-recovery-codes");
            return response.data;
        },
        async getRecoveryCodes() {
            this.processing = true;
            this.recoveryCodes = await this.retrieveRecoveryCodes();
            this.processing = false
            this.showRecoveryCodes = true;
        },
        copyCodes() {
            const codesText = this.recoveryCodes.join('\n');
            navigator.clipboard.writeText(codesText).then(() => {
                console.log('Recovery codes copied to clipboard');
            }).catch(err => {
                console.error('Failed to copy recovery codes:', err);
            });
        },
        downloadCodes() {
            const codesText = this.recoveryCodes.join('\n');
            const blob = new Blob([codesText], { type: 'text/plain' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'recovery-codes.txt';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        },
        async refreshCodes() {
            this.processing = true;
            await axios.post("/user/two-factor-recovery-codes",{});
            this.recoveryCodes = await this.retrieveRecoveryCodes()
            this.processing = false;
        },
        enable() {
            this.enableForm.post('/user/two-factor-authentication', {
                preserveState: true,
                onSuccess: () => {
                    axios.get('/user/two-factor-qr-code').then((response) => {
                        this.enabling = true;
                        this.qrCode = response.data.svg;
                        this.qrCodeUrl = response.data.url;
                    })
                },
                onError: () => {
                    toast.error("Unable to enable 2FA");
                }
            })
        },
        confirm() {
            axios.post(
                '/user/confirmed-two-factor-authentication',
                { code: this.pinValue },
            )
                .then((response) => {
                    this.isConfirmed = true;
                    this.pinValue = '';
                    this.pinError = null;
                    this.enabling = false;
                })
                .catch((error) => {
                    this.pinError = error.response.data.message || 'Invalid verification code';
                });
        },
        disable() {
            this.disableForm.delete('/user/two-factor-authentication', {
                preserveState: true,
                onSuccess: () => {
                    this.isConfirmed = false;
                    toast.success("2FA has been disabled.");
                },
                onError: () => {
                    toast.error("Unable to disable 2FA");
                }
            })
        }
    },
    computed: {
    },
};
</script>
