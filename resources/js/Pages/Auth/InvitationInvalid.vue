<script setup lang="ts">
import { LteAlert } from '@adminlte/vue';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import { login } from '@/routes';
</script>

<template>
    <div>
        <Head :title="trans('authentication.invitation.invalid_title')" />

        <LteAlert
            theme="warning"
            icon="bi-exclamation-triangle"
            :title="trans('authentication.invitation.invalid_title')"
        >
            {{ trans('authentication.invitation.invalid_text') }}
        </LteAlert>

        <p class="mb-0">
            <Link :href="login.url()">{{ trans('authentication.invitation.invalid_back') }}</Link>
        </p>
    </div>
</template>
