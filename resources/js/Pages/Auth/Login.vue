<script setup lang="ts">
import { LteAlert, LteButton, LteInput } from '@adminlte/vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import { request as passwordRequest } from '@/routes/password';
import { store } from '@/routes/login';

defineProps<{
    canResetPassword: boolean;
    status: string | null;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post(store.url(), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('authentication.login.title')" />

        <p class="login-box-msg">{{ trans('authentication.login.intro') }}</p>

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

            <LteInput
                id="password"
                v-model="form.password"
                type="password"
                :label="trans('authentication.fields.password')"
                :error="form.errors.password"
                autocomplete="current-password"
                required
            />

            <div class="form-check mb-3">
                <input
                    id="remember"
                    v-model="form.remember"
                    class="form-check-input"
                    type="checkbox"
                />
                <label class="form-check-label" for="remember">
                    {{ trans('authentication.fields.remember') }}
                </label>
            </div>

            <div class="d-grid mb-3">
                <LteButton type="submit" theme="primary" :disabled="form.processing">
                    {{ trans('authentication.login.submit') }}
                </LteButton>
            </div>
        </form>

        <p v-if="canResetPassword" class="mb-1">
            <Link :href="passwordRequest.url()">
                {{ trans('authentication.login.forgot_password') }}
            </Link>
        </p>
        <p class="mb-0 text-body-secondary small">
            {{ trans('authentication.login.no_account') }}
        </p>
    </div>
</template>
