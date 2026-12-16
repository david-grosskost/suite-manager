<script setup lang="ts">
import { LteButton, LteInput } from '@adminlte/vue';
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import NewPasswordFields from '@/Components/NewPasswordFields.vue';
import { update } from '@/routes/password';

const props = defineProps<{
    token: string;
    email: string;
}>();

setLayoutProps({
    heading: trans('authentication.reset_password.title'),
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post(update.url(), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('authentication.reset_password.title')" />

        <form novalidate @submit.prevent="submit">
            <LteInput
                id="email"
                v-model="form.email"
                type="email"
                :label="trans('authentication.fields.email')"
                :error="form.errors.email"
                autocomplete="username"
                required
            />

            <NewPasswordFields
                v-model:password="form.password"
                v-model:confirmation="form.password_confirmation"
                :error="form.errors.password"
            />

            <div class="d-grid">
                <LteButton type="submit" theme="primary" :disabled="form.processing">
                    {{ trans('authentication.reset_password.submit') }}
                </LteButton>
            </div>
        </form>
    </div>
</template>
