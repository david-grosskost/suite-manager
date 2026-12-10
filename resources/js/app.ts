import '@adminlte/vue/css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import 'overlayscrollbars/overlayscrollbars.css';
// Bootstrap's JavaScript: dropdowns, modals, offcanvas.
import 'bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { I18n, i18nVue, trans } from 'laravel-vue-i18n';

import AppLayout from '@/Layouts/AppLayout.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';

// Every text comes from lang/fr (PHP files turned into lang/php_fr.json by
// the laravel-vue-i18n Vite plugin), bundled with the page.
const translations = import.meta.glob<{ default: Record<string, string> }>('../../lang/*.json', {
    eager: true,
});

const i18nOptions = {
    lang: document.documentElement.lang || 'fr',
    resolve: (lang: string) => translations[`../../lang/${lang}.json`]?.default ?? {},
};

// The library applies them a moment after it starts: the app waits for them,
// so no key is ever shown. Vue templates would catch up, but DataTables reads
// its texts (column titles, cells) only once.
const translationsLoaded = new Promise<void>((resolve) => {
    I18n.getSharedInstance({ ...i18nOptions, onLoad: () => resolve() });
});

void translationsLoaded.then(() =>
    createInertiaApp({
        pages: './Pages',
        title: (title) => {
            const appName = trans('common.app_name');
            return title ? `${title} - ${appName}` : appName;
        },
        // Auth/* pages are shown to people not signed in, without the sidebar.
        layout: (name) => (name.startsWith('Auth/') ? AuthLayout : AppLayout),
        withApp: (app) => {
            app.use(i18nVue, i18nOptions);
        },
        progress: {
            color: '#0d6efd',
        },
    }),
);
