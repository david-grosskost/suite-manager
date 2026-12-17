<script setup lang="ts">
import { LteButton } from '@adminlte/vue';
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import NewPasswordFields from '@/Components/NewPasswordFields.vue';

const props = defineProps<{
    name: string;
    email: string;
    // The signed link itself: the server checks its signature again.
    submitUrl: string;
}>();

setLayoutProps({
    heading: trans('authentication.invitation.title'),
});

const form = useForm({
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post(props.submitUrl, {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('authentication.invitation.title')" />

        <p class="login-box-msg">
            {{ trans('authentication.invitation.intro', { name, email }) }}
        </p>

        <form novalidate @submit.prevent="submit">
            <!-- Lets password managers save the password with the right account. -->
            <input type="email" class="d-none" :value="email" autocomplete="username" readonly />

            <NewPasswordFields
                v-model:password="form.password"
                v-model:confirmation="form.password_confirmation"
                :error="form.errors.password"
            />

            <div class="d-grid">
                <LteButton type="submit" theme="primary" :disabled="form.processing">
                    {{ trans('authentication.invitation.submit') }}
                </LteButton>
            </div>
        </form>
    </div>
</template>
