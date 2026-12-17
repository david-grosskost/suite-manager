<script setup lang="ts">
import { LteAlert, LteButton, LteInput } from '@adminlte/vue';
import { Head, Link, setLayoutProps, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import { login } from '@/routes';
import { email } from '@/routes/password';

defineProps<{
    status: string | null;
}>();

setLayoutProps({
    heading: trans('authentication.forgot_password.heading'),
});

const form = useForm({
    email: '',
});

function submit(): void {
    form.post(email.url());
}
</script>

<template>
    <div>
        <Head :title="trans('authentication.forgot_password.title')" />

        <LteAlert v-if="status" theme="success">{{ status }}</LteAlert>

        <form novalidate @submit.prevent="submit">
            <LteInput
                id="email"
                v-model="form.email"
                type="email"
                :label="trans('authentication.fields.email')"
                :error="form.errors.email"
                autocomplete="username"
                autofocus
                required
            />

            <div class="d-grid mb-3">
                <LteButton type="submit" theme="primary" :disabled="form.processing">
                    {{ trans('authentication.forgot_password.submit') }}
                </LteButton>
            </div>
        </form>

        <p class="mb-0">
            <Link :href="login.url()">{{ trans('authentication.forgot_password.back') }}</Link>
        </p>
    </div>
</template>
