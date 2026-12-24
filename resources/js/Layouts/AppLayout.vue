<script setup lang="ts">
import type { MenuNode, TopbarUser } from '@adminlte/vue';
import { LteDashboardLayout, LteToast } from '@adminlte/vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

import SidebarLink from '@/Components/SidebarLink.vue';
import { configuration, home, logout } from '@/routes';
import clientRoutes from '@/routes/clients';
import demoRoutes from '@/routes/demos';
import extensionRoutes from '@/routes/extensions';
import hostingRoutes from '@/routes/hosting';
import hostingProviderRoutes from '@/routes/hosting-providers';
import monitoringRoutes from '@/routes/monitoring';
import profileRoutes from '@/routes/profile';
import serverRoutes from '@/routes/servers';
import userRoutes from '@/routes/users';

const page = usePage();

// Left sidebar, always: collapsible groups (AdminLTE treeview). Each entry only
// for the people allowed to open it, and a group without any entry is hidden. The
// group of the current page opens by itself, its entry highlighted. The entries
// still to come are listed in docs/plan.md.
function group(text: string, icon: string, children: (MenuNode | false)[]): MenuNode[] {
    const visible = children.filter((child): child is MenuNode => child !== false);

    return visible.length > 0 ? [{ type: 'group', text, icon, children: visible }] : [];
}

const menu = computed<MenuNode[]>(() => {
    const can = page.props.auth.can;

    return [
        { type: 'item', text: trans('common.menu.home'), href: home.url(), icon: 'bi-house' },
        ...group(trans('common.menu.projects'), 'bi-kanban', [
            can.view_clients && {
                type: 'item',
                text: trans('common.menu.clients'),
                href: clientRoutes.index.url(),
                icon: 'bi-briefcase',
            },
            can.view_demos && {
                type: 'item',
                text: trans('common.menu.demos'),
                href: demoRoutes.index.url(),
                icon: 'bi-display',
            },
            can.manage_extensions && {
                type: 'item',
                text: trans('common.menu.extensions'),
                href: extensionRoutes.index.url(),
                icon: 'bi-puzzle',
            },
            // Every tab of the page lives under this address.
            (can.manage_repositories || can.manage_sales_account) && {
                type: 'item',
                text: trans('common.menu.configuration'),
                href: configuration.url(),
                icon: 'bi-sliders',
            },
        ]),
        ...group(trans('common.menu.hosting'), 'bi-hdd-network', [
            can.manage_servers && {
                type: 'item',
                text: trans('common.menu.servers'),
                href: serverRoutes.index.url(),
                icon: 'bi-hdd-stack',
            },
            can.manage_servers && {
                type: 'item',
                text: trans('common.menu.hosting_providers'),
                href: hostingProviderRoutes.index.url(),
                icon: 'bi-building',
            },
            can.manage_servers && {
                type: 'item',
                text: trans('common.menu.hosting_configuration'),
                href: hostingRoutes.configuration.url(),
                icon: 'bi-sliders',
            },
            can.view_monitoring && {
                type: 'item',
                text: trans('common.menu.monitoring'),
                href: monitoringRoutes.index.url(),
                icon: 'bi-activity',
            },
        ]),
        ...group(trans('common.menu.administration'), 'bi-gear', [
            can.manage_users && {
                type: 'item',
                text: trans('common.menu.users'),
                href: userRoutes.index.url(),
                icon: 'bi-people',
            },
        ]),
    ];
});

// The application's version, on the right of the footer.
const version = computed(() =>
    page.props.version ? trans('common.version', { version: page.props.version }) : '',
);

const currentPath = computed(() => page.url.split('?')[0] ?? '/');

// AdminLTE shows a picture in the top bar: the user's initials, drawn here.
function initialsAvatar(name: string): string {
    const initials = name
        .split(/\s+/)
        .filter((part) => part !== '')
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
    const svg =
        `<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160">` +
        `<rect width="160" height="160" fill="#0d6efd"/>` +
        `<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#fff" ` +
        `font-family="sans-serif" font-size="64">${initials}</text></svg>`;

    return `data:image/svg+xml,${encodeURIComponent(svg)}`;
}

const user = computed<TopbarUser | undefined>(() => {
    const authUser = page.props.auth.user;

    return authUser
        ? {
              name: authUser.name,
              image: initialsAvatar(authUser.name),
              role: authUser.role ?? undefined,
          }
        : undefined;
});

// No global search: AdminLTE's layout does not let its topbar drop the search
// button (hidden in the styles below), and its command palette opens on Ctrl+K /
// Cmd+K. The shortcut is stopped before it reaches the palette's listener on the
// document (the browser keeps its own use of it).
function blockSearchShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.stopPropagation();
    }
}

onMounted(() => window.addEventListener('keydown', blockSearchShortcut, true));
onBeforeUnmount(() => window.removeEventListener('keydown', blockSearchShortcut, true));

// AdminLTE's styles animate the sidebar only once the body has the app-loaded
// class, which its own script adds and the Vue package does not. It is added
// after the first paint, so the page does not animate while it loads.
let appLoadedFrame = 0;

onMounted(() => {
    appLoadedFrame = requestAnimationFrame(() => {
        appLoadedFrame = requestAnimationFrame(() => document.body.classList.add('app-loaded'));
    });
});
onBeforeUnmount(() => {
    cancelAnimationFrame(appLoadedFrame);
    document.body.classList.remove('app-loaded');
});

function signOut(): void {
    router.post(logout.url());
}

// Message of the last action, shown as a toast at the top right that closes by
// itself: sent by the server (Inertia::flash) or set in the page after a
// request without a visit (router.flash). Inertia's « flash » event comes each
// time, even with the same message as before. The toast opens after a render:
// LteToast starts its timer only when it is opened.
const flashMessage = ref<string | null>(null);
const flashIsError = ref(false);
const flashOpen = ref(false);

function showFlash(flash: { success?: string; error?: string }): void {
    const message = flash.error ?? flash.success;
    flashOpen.value = false;
    flashMessage.value = message ?? null;
    flashIsError.value = flash.error !== undefined;
    if (message) {
        void nextTick(() => {
            flashOpen.value = true;
        });
    }
}

// The message of the page first shown, then each new one.
onMounted(() => showFlash(page.flash));
const stopFlashListener = router.on('flash', (event) => showFlash(event.detail.flash));
onBeforeUnmount(stopFlashListener);
</script>

<template>
    <LteDashboardLayout
        :menu-items="menu"
        :current-path="currentPath"
        :link-component="SidebarLink"
        :logo-href="home.url()"
        :user="user"
        :footer-right-text="version"
        sidebar-theme="dark"
        fixed-sidebar
        fixed-header
    >
        <template #logo>
            <b>{{ trans('common.app_name') }}</b>
        </template>

        <template #user-menu="{ user: topbarUser }">
            <li class="user-header text-bg-primary">
                <img :src="topbarUser.image" class="rounded-circle shadow" alt="" />
                <p>
                    {{ topbarUser.name }}
                    <small v-if="topbarUser.role">{{ topbarUser.role }}</small>
                </p>
            </li>
            <li class="user-footer d-flex justify-content-between gap-2">
                <Link :href="profileRoutes.edit.url()" class="btn btn-default btn-flat text-nowrap">
                    <i class="bi bi-person-gear me-1" aria-hidden="true"></i>
                    {{ trans('profile.menu') }}
                </Link>
                <button type="button" class="btn btn-default btn-flat text-nowrap" @click="signOut">
                    <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>
                    {{ trans('authentication.logout') }}
                </button>
            </li>
        </template>

        <div class="toast-container position-fixed end-0 p-3 app-toasts">
            <LteToast
                v-model="flashOpen"
                :theme="flashIsError ? 'danger' : 'success'"
                :delay="flashIsError ? 10000 : 5000"
            >
                <div class="d-flex align-items-start gap-2">
                    <i
                        :class="`bi ${flashIsError ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'}`"
                        aria-hidden="true"
                    ></i>
                    <span class="me-auto">{{ flashMessage }}</span>
                    <button
                        type="button"
                        class="btn-close btn-close-white"
                        :aria-label="trans('common.close')"
                        @click="flashOpen = false"
                    ></button>
                </div>
            </LteToast>
        </div>

        <slot />

        <template #footer>
            <strong>{{ trans('common.app_name') }}</strong>
        </template>
    </LteDashboardLayout>
</template>

<style>
/* One frame colour for the content boxes (lists, form tabs, sub-cards), readable on
   the page background in light and dark mode. */
:root {
    --app-frame-border: rgba(var(--bs-emphasis-color-rgb), 0.2);
}

.app-content .card {
    --bs-card-border-color: var(--app-frame-border);
}

/* Tabs whose content sits in a frame joined to the tab (forms, lists), so one sees
   what each tab holds. */
.framed-tabs .nav-tabs {
    --bs-nav-tabs-border-color: var(--app-frame-border);
    --bs-nav-tabs-link-active-border-color: var(--app-frame-border) var(--app-frame-border)
        var(--bs-body-bg);
}

/* Every tab is outlined on the content background, so it reads as a tab on the page
   background; the active one is bold and in the primary colour. */
.framed-tabs .nav-tabs .nav-link {
    background-color: var(--bs-body-bg);
}

/* Grey, still readable (contrast above 4.5:1) in light and dark mode. */
.framed-tabs .nav-tabs .nav-link:not(.active) {
    color: rgba(var(--bs-emphasis-color-rgb), 0.55);
    border-color: var(--app-frame-border);
}

.framed-tabs .nav-tabs .nav-link:not(.active):hover {
    color: var(--bs-emphasis-color);
}

.framed-tabs .nav-tabs .nav-link.active {
    color: var(--bs-primary);
    font-weight: 600;
}

.framed-tabs .nav-tabs .nav-item + .nav-item {
    margin-left: 0.25rem;
}

/* No global search (see blockSearchShortcut). */
.app-header .nav-item:has(> a > .bi-search) {
    display: none;
}

/* The user menu fits "Mon profil" and "Se déconnecter" side by side. */
.dropdown-menu:has(.user-footer) {
    min-width: 19rem;
}

/* Toasts sit under the fixed top bar, above the content. */
.app-toasts {
    top: 3.5rem;
    z-index: 1090;
}

.framed-tabs .tab-content {
    padding: 1rem;
    background-color: var(--bs-body-bg);
    border: var(--bs-border-width) solid var(--app-frame-border);
    border-top: 0;
    border-radius: 0 0 var(--bs-border-radius) var(--bs-border-radius);
}
</style>
