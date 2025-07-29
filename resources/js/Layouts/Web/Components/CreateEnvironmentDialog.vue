<template>
    <Modal title="Create Environment" :close="() => open = false" :is-open="open" inner-class="p-0">
        <Stages ref="stages">
            <Stage :stage="1" title="Information">
                <form>
                    <Card2 inner-class="p-3 space-y-3">
                        <Input type="text" size="sm" label="Environment Name" required v-model="name" :error="errors.name" />
                        <Input type="text" size="sm" label="Classification" placeholder="e.g. Production" v-model="classification" :error="errors.classification" required />
                        <Input type="url" size="sm" label="Environment URL" placeholder="" v-model="base_url" :error="errors.base_url"  />
                        <template #footer>
                            <div class="flex items-center justify-between">
                                <div></div>
                                <div><Button size="sm" variant="primary" @click.prevent="upsertEnvironment" :disabled="processing" :loading="processing">{{ environment_id ? "Update" : "Create" }}<ChevronsRight class="size-4" /></Button></div>
                            </div>
                        </template>
                    </Card2>
                </form>
            </Stage>

            <Stage :stage="2" title="Install Agent">
                <Card2 inner-class="p-3 space-y-2 text-sm text-gray-600">
                    <p>Install the Nightwatch package</p>
                    <Code class="mb-6">composer require laravel/nightwatch</Code>
                    <p>Add the token and URL to your environment variables</p>
                    <Code class="mb-6">
                        NIGHTWATCH_TOKEN={{ token }}<br />NIGHTWATCH_URL=https://example.com
                    </Code>
                    <p>Configure Nightwatch to capture logs</p>
                    <Code>LOG_CHANNEL=nightwatch</Code>
                    <template #footer>
                        <div class="flex items-center justify-between">
                            <div><Button size="sm" variant="secondary" @click.prevent="previousStage"><ChevronsLeft class="size-4" />Back</Button></div>
                            <div><Button size="sm" variant="primary" @click.prevent="nextStage">Next<ChevronsRight class="size-4" /></Button></div>
                        </div>
                    </template>
                </Card2>
            </Stage>

            <Stage :stage="3" title="Sampling">
                <Card2 inner-class="p-3 space-y-2 text-sm text-gray-600">
                    <p>Sampling reduces the number of events captured to manage your usage and is configured via the .env file. We recommend starting at 10% for request sampling and adjusting as needed.</p>
                    <Code class="mb-6">NIGHTWATCH_REQUEST_SAMPLE_RATE=0.1</Code>
                    <p>If you wish to exclude certain types of events, you can use one of the following options within your .env file</p>
                    <Code class="mb-6">
                        NIGHTWATCH_IGNORE_CACHE_EVENTS=true<br />NIGHTWATCH_IGNORE_MAIL=true<br />NIGHTWATCH_IGNORE_NOTIFICATIONS=true<br />NIGHTWATCH_IGNORE_OUTGOING_REQUESTS=true<br />NIGHTWATCH_IGNORE_QUERIES=true
                    </Code>
                    <p>Learn more about <a href="https://nightwatch.laravel.com/docs/agent/sampling" target="_blank" class="text-primary hover:text-secondary transition-all duration-300">additional sampling options</a></p>
                    <template #footer>
                        <div class="flex items-center justify-between">
                            <div><Button size="sm" variant="secondary" @click.prevent="previousStage"><ChevronsLeft class="size-4" />Back</Button></div>
                            <div><Button size="sm" variant="primary" @click.prevent="nextStage">Next<ChevronsRight class="size-4" /></Button></div>
                        </div>
                    </template>
                </Card2>
            </Stage>

            <Stage :stage="4" title="Setup Agent">
                <Card2 inner-class="p-3 space-y-2 text-sm text-gray-600">
                    <p>Run the Nightwatch Agent</p>
                    <Code>php artisan nightwatch:agent</Code>
                    <template #footer>
                        <div class="flex items-center justify-between">
                            <div><Button size="sm" variant="secondary" @click.prevent="previousStage"><ChevronsLeft class="size-4" />Back</Button></div>
                            <div><Button size="sm" variant="primary" @click.prevent="complete">Complete<Check class="size-4" /></Button></div>
                        </div>
                    </template>
                </Card2>
            </Stage>
        </Stages>
    </Modal>
</template>

<script>
import Stages from "@/Components/Stages/Stages.vue";
import Stage from "@/Components/Stages/Stage.vue";
import Modal from "@/Components/Modal.vue";
import Input from "@/Components/Form/Input.vue";
import Button from "@/Components/Form/Button.vue";
import {ChevronsRight, ChevronsLeft, Check} from 'lucide-vue-next';
import Card2 from "@/Components/Card2.vue";
import Code from "@/Components/Code.vue";
import { eventBus } from '@/eventBus';
import {router} from "@inertiajs/vue3";

export default {
    name: "CreateEnvironmentDialog",
    components: {Code, Card2, Button, Input, Modal, Stage, Stages, ChevronsRight, ChevronsLeft, Check},
    data() {
        return {
            open: false,
            environment_id: null,
            token: '',
            name: '',
            classification: '',
            base_url: '',
            errors: {},
            processing: false,
        }
    },
    mounted() {
        eventBus.on('open-environment-dialog', () => {
            this.onOpen();
            this.open = true;
        });
    },
    beforeUnmount() {
        eventBus.off('open-environment-dialog');
    },
    methods: {
        getEnvironmentPayload() {
            return {
                name: this.name,
                classification: this.classification,
                base_url: this.base_url,
            }
        },
        upsertEnvironment() {
            this.processing = true;
            this.errors = {};

            if (this.environment_id === null)
            {
                axios.post("/environment", this.getEnvironmentPayload())
                    .then((response) => {
                        this.environment_id = response.data.id;
                        this.token = response.data.token;
                        this.processing = false;
                        this.nextStage();
                    })
                    .catch((error) => {
                        this.errors = this.getFieldErrors(error.response);
                        this.processing = false;
                    })
            }
            else {
                axios.patch("/environment/" + this.environment_id, this.getEnvironmentPayload())
                    .then(() => {
                        this.processing = false;
                        this.nextStage();
                    })
                    .catch((error) => {
                        this.errors = this.getFieldErrors(error.response);
                        this.processing = false;
                    })
            }
        },
        getFieldErrors(errorResponse) {
            if (errorResponse?.data?.errors) {
                const errors = errorResponse.data.errors;
                const fieldErrors = {};

                Object.keys(errors).forEach(field => {
                    fieldErrors[field] = errors[field][0];
                });

                return fieldErrors;
            }
            return {};
        },
        nextStage() {
            this.$refs.stages.nextStage();
        },
        previousStage() {
            this.$refs.stages.previousStage();
        },
        complete() {
            this.open = false;
            router.visit("/environment/" + this.environment_id + "/dashboard");
        },
        onOpen() {
            this.environment_id = null;
            this.name = '';
            this.classification = '';
            this.base_url = '';
            this.token = '';
            this.errors = {};
            this.processing = false;
        }
    }
}
</script>
