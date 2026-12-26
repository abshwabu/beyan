import './bootstrap';
import { createApp, h } from 'vue';
import { createInertiaApp, router, usePage } from '@inertiajs/vue3';
import TenantLayout from './Layouts/TenantLayout.vue';
import { translateKey } from './composables/useI18n';

const safeRoute = (...args) => {
    if (typeof window !== 'undefined' && typeof window.route === 'function') {
        return window.route(...args);
    }
    return '#';
};

const syncDocumentDirection = (page) => {
    if (typeof document === 'undefined' || !page) return;
    const locale = page.props?.i18n?.locale || page.props?.locale || 'en';
    const direction = page.props?.i18n?.direction || page.props?.direction || (locale === 'ar' ? 'rtl' : 'ltr');
    document.documentElement.setAttribute('dir', direction);
    document.documentElement.setAttribute('lang', locale);
};

// Synchronize document <html> dir and lang attributes on every Inertia page navigation
if (typeof document !== 'undefined') {
    router.on('navigate', (event) => {
        syncDocumentDirection(event.detail.page);
    });
}

const pages = import.meta.glob('./Pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} - Beyan` : 'Beyan'),
    resolve: async (name) => {
        const loader = pages[`./Pages/${name}.vue`];
        if (!loader) {
            throw new Error(`Inertia page not found: ./Pages/${name}.vue`);
        }

        const page = await loader();

        const isStandalone =
            name === 'Landing' ||
            name === 'Billing/Suspended' ||
            name.startsWith('Auth/') ||
            name.startsWith('Platform/') ||
            name.startsWith('Legal/');

        if (page && page.default && !isStandalone && page.default.layout === undefined) {
            page.default.layout = TenantLayout;
        }

        return page;
    },
    setup({ el, App, props, plugin }) {
        syncDocumentDirection(props.initialPage);

        const vueApp = createApp({ render: () => h(App, props) });

        const activeRoute =
            typeof window !== 'undefined' && typeof window.route === 'function'
                ? window.route
                : safeRoute;

        const translate = (key, fallback = null, params = {}) => {
            const page = usePage();
            return translateKey(page.props?.i18n?.translations || {}, key, fallback, params);
        };

        vueApp.config.globalProperties.route = activeRoute;
        vueApp.config.globalProperties.$t = translate;
        vueApp.provide('route', activeRoute);
        vueApp.provide('$t', translate);

        vueApp
            .use(plugin)
            .mixin({
                methods: {
                    route: activeRoute,
                    $t: translate,
                },
            })
            .mount(el);
    },
});
