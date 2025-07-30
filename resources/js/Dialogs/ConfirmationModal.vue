<template>
    <Modal
        :is-open="isOpen"
        :close="handleCancel"
        :title="title"
        size="sm"
    >
        <div class="flex items-center p-2">
            <div :class="iconClasses" class="flex-shrink-0 w-20 h-20 rounded-full flex items-center justify-center mr-8">
                <component :is="iconComponent" class="w-12 h-12" />
            </div>
            <p class="text-gray-700 flex-1">{{ description }}</p>
        </div>
        <template #footer>
            <div class="flex justify-end space-x-3">
                <Button
                    variant="secondary"
                    size="sm"
                    @click="handleCancel"
                >Cancel</Button>
                <Button
                    :variant="type === 'danger' ? 'danger' : 'primary'"
                    size="sm"
                    @click="handleConfirm"
                >{{ confirmText }}</Button>
            </div>
        </template>
    </Modal>
</template>

<script>
import Modal from '@/Components/Modal.vue';
import { AlertTriangle, Info, AlertCircle, CheckCircle } from 'lucide-vue-next';
import Card from "@/Components/Card.vue";
import Button from "@/Components/Form/Button.vue";

export default {
    name: 'ConfirmationModal',
    components: {
        Button,
        Card,
        Modal,
        AlertTriangle,
        Info,
        AlertCircle,
        CheckCircle
    },
    data() {
        return {
            isOpen: false,
            type: 'info',
            title: '',
            description: '',
            confirmText: 'Confirm',
            resolvePromise: null,
            onConfirmCallback: null,
            typeConfig: {
                danger: {
                    icon: 'AlertTriangle',
                    iconClass: 'bg-red-100 text-red-600',
                    buttonClass: 'bg-red-600 hover:bg-red-700 focus:ring-red-500'
                },
                warning: {
                    icon: 'AlertCircle',
                    iconClass: 'bg-yellow-100 text-yellow-600',
                    buttonClass: 'bg-yellow-600 hover:bg-yellow-700 focus:ring-yellow-500'
                },
                info: {
                    icon: 'Info',
                    iconClass: 'bg-blue-100 text-blue-600',
                    buttonClass: 'bg-blue-600 hover:bg-blue-700 focus:ring-blue-500'
                },
                success: {
                    icon: 'CheckCircle',
                    iconClass: 'bg-green-100 text-green-600',
                    buttonClass: 'bg-green-600 hover:bg-green-700 focus:ring-green-500'
                }
            }
        };
    },
    computed: {
        currentTypeConfig() {
            return this.typeConfig[this.type] || this.typeConfig.info;
        },
        iconComponent() {
            return this.currentTypeConfig.icon;
        },
        iconClasses() {
            return this.currentTypeConfig.iconClass;
        },
        confirmButtonClasses() {
            return this.currentTypeConfig.buttonClass;
        }
    },
    methods: {
        show(options) {
            this.type = options.type || 'info';
            this.title = options.title || 'Confirm';
            this.description = options.description || 'Are you sure?';
            this.confirmText = options.confirmText || 'Confirm';
            this.onConfirmCallback = options.onConfirm || null;
            this.isOpen = true;

            if (options.onConfirm) {
                return;
            }

            // Promise style
            return new Promise((resolve) => {
                this.resolvePromise = resolve;
            });
        },
        handleConfirm() {
            this.isOpen = false;

            if (this.onConfirmCallback) {
                this.onConfirmCallback();
                this.onConfirmCallback = null;
            } else if (this.resolvePromise) {
                this.resolvePromise(true);
                this.resolvePromise = null;
            }
        },
        handleCancel() {
            this.isOpen = false;

            if (this.resolvePromise) {
                // Promise style
                this.resolvePromise(false);
                this.resolvePromise = null;
            }

            this.onConfirmCallback = null;
        }
    }
};
</script>
