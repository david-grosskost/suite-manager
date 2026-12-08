import '@adminlte/vue/css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import 'overlayscrollbars/overlayscrollbars.css';
// Bootstrap's JavaScript: dropdowns, modals, offcanvas.
import 'bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { i18nVue, trans } from 'laravel-vue-i18n';

import AppLayout from '@/Layouts/AppLayout.vue';

// Every text comes from lang/fr (PHP files turned into lang/php_fr.json by
// the laravel-vue-i18n Vite plugin), loaded with the page: no flash of keys.
const translations = import.meta.glob<{ default: Record<string, string> }>('../../lang/*.json', {
    eager: true,
});

void createInertiaApp({
    pages: './Pages',
    title: (title) => {
        const appName = trans('common.app_name');
        return title ? `${title} - ${appName}` : appName;
    },
    layout: () => AppLayout,
    withApp: (app) => {
        app.use(i18nVue, {
            lang: document.documentElement.lang || 'fr',
            resolve: (lang: string) => translations[`../../lang/${lang}.json`]?.default ?? {},
        });
    },
    progress: {
        color: '#0d6efd',
    },
});
