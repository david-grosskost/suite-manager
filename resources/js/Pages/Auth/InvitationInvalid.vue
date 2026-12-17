<script setup lang="ts">
import { LteAlert } from '@adminlte/vue';
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import { login } from '@/routes';

setLayoutProps({
    heading: trans('authentication.invitation.invalid_title'),
});
</script>

<template>
    <div>
        <Head :title="trans('authentication.invitation.invalid_title')" />

        <LteAlert theme="warning">
            {{ trans('authentication.invitation.invalid_text') }}
        </LteAlert>

        <p class="mb-0">
            <Link :href="login.url()">{{ trans('authentication.invitation.invalid_back') }}</Link>
        </p>
    </div>
</template>
