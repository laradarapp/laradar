import './bootstrap';
import { createApp, h } from 'vue'
import {createInertiaApp, router} from '@inertiajs/vue3'
import {toast} from "vue-sonner";

createInertiaApp({
    resolve: name => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true })
        return pages[`./Pages/${name}.vue`]
    },
    setup({ el, App, props, plugin }) {
        createApp({
            render: () => h(App, props),
            progress: {
                delay: 0,
                color: '#29d',
                includeCSS: true,
            }
        })
            .use(plugin)
            .mount(el)
    },
});

router.on('success', (event) => {
    const { page } = event.detail;
    if (page.props.flash.success) {
        toast.success(page.props.flash.success);
    }
});
