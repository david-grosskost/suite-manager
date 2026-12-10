<script setup lang="ts">
import { LteAuthLayout } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

import { login } from '@/routes';
</script>

<template>
    <!-- Pages of people not signed in: sign-in, forgotten password, invitation. -->
    <LteAuthLayout variant="v2" :logo-href="login.url()">
        <template #logo>
            <h1 class="mb-0">
                <b>{{ trans('common.app_name') }}</b>
            </h1>
        </template>

        <slot />
    </LteAuthLayout>
</template>

<style>
/* The application name above the form is a link, not underlined. */
.login-box .card-header a {
    text-decoration: none;
}
</style>
