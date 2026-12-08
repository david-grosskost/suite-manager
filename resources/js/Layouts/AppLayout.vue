<script setup lang="ts">
import type { MenuNode } from '@adminlte/vue';
import { LteDashboardLayout } from '@adminlte/vue';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import { home } from '@/routes';

const page = usePage();

// Left sidebar, always. Items will depend on the user's permissions (step 3).
const menu = computed<MenuNode[]>(() => [
    { type: 'item', text: trans('common.menu.home'), href: home.url(), icon: 'bi-house' },
]);

const currentPath = computed(() => page.url.split('?')[0] ?? '/');
</script>

<template>
    <LteDashboardLayout
        :menu-items="menu"
        :current-path="currentPath"
        :link-component="Link"
        :logo-href="home.url()"
        footer-right-text=""
        sidebar-theme="dark"
        navbar-class="no-user-menu"
        fixed-sidebar
        fixed-header
    >
        <template #logo>
            <b>{{ trans('common.app_name') }}</b>
        </template>

        <slot />

        <template #footer>
            <strong>{{ trans('common.app_name') }}</strong>
        </template>
    </LteDashboardLayout>
</template>

<style>
/*
 * AdminLTE always shows a user menu, with a sample user when none is given.
 * Hidden until sign-in exists (step 3), which passes the signed-in user.
 */
.no-user-menu .user-menu {
    display: none;
}
</style>
