<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted } from 'vue';

import { login } from '@/routes';

/**
 * Each page gives the heading above its form (setLayoutProps). The application
 * name stays at the top left.
 */
withDefaults(
    defineProps<{
        heading?: string | null;
    }>(),
    {
        heading: null,
    },
);

/** The application name in two parts: the last word takes the primary colour. */
const appName = computed(() => {
    const name = trans('common.app_name');
    const lastSpace = name.lastIndexOf(' ');

    return {
        first: name.slice(0, lastSpace + 1),
        last: name.slice(lastSpace + 1),
    };
});

/**
 * The markup of AdminLTE's LteAuthLayout (variant v2), whose heading is always
 * a link: here the heading is plain text.
 */
const bodyClasses = ['login-page', 'bg-body-secondary'];

onMounted(() => document.body.classList.add(...bodyClasses));
onBeforeUnmount(() => document.body.classList.remove(...bodyClasses));
</script>

<template>
    <!-- Pages of people not signed in: sign-in, forgotten password, invitation. -->
    <div class="login-box">
        <Link :href="login.url()" class="auth-app-name text-body fw-bold fs-5">
            {{ appName.first }}<span class="text-primary">{{ appName.last }}</span>
        </Link>

        <div class="card card-outline card-primary">
            <div class="card-header text-center">
                <h1 class="h3 mb-0">{{ heading ?? trans('common.app_name') }}</h1>
            </div>
            <div class="card-body login-card-body">
                <slot />
            </div>
        </div>
    </div>
</template>

<style>
.auth-app-name {
    position: fixed;
    top: 1rem;
    left: 1.5rem;
    text-decoration: none;
}
</style>
