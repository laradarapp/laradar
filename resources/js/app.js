import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { startFocus } from '@/composables/focus.js';
import { startTheme } from '@/composables/theme.js';
import AppLayout from '@/Layouts/AppLayout.vue';

const pages = import.meta.glob('./Pages/**/*.vue');

startTheme();
startFocus();

createInertiaApp({
    title: (title) => (title ? `${title} · Laradar` : 'Laradar'),
    resolve: async (name) => {
        const page = (await pages[`./Pages/${name}.vue`]()).default;

        // A page opts out with defineOptions({ layout: false }).
        page.layout ??= AppLayout;

        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});
