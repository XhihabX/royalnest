import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { toBnDigits, formatBnNumber, formatBnCurrency } from './Utils/bnDigits';

const appName = import.meta.env.VITE_APP_NAME || 'Royal Nest Restaurant ERP';

createInertiaApp({
    title: (title) => title ? `${title} - ${appName}` : appName,
    resolve: (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        const vueApp = createApp({ render: () => h(App, props) }).use(plugin);
        vueApp.config.globalProperties.$bn = toBnDigits;
        vueApp.config.globalProperties.$bnNum = formatBnNumber;
        vueApp.config.globalProperties.$tk = formatBnCurrency;
        return vueApp.mount(el);
    },
    progress: {
        color: '#059669',
    },
});
