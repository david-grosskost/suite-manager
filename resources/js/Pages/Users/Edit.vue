<script setup lang="ts">
import { LteAppContent } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import UserForm from '@/Components/UserForm.vue';
import { home } from '@/routes';
import userRoutes from '@/routes/users';
import type { Option, User } from '@/types/users';

const props = defineProps<{
    user: User;
    roles: Option[];
}>();

const form = useForm({
    first_name: props.user.first_name,
    last_name: props.user.last_name,
    email: props.user.email,
    role: props.user.role?.value ?? '',
});

function submit(): void {
    form.put(userRoutes.update.url(props.user.id));
}
</script>

<template>
    <div>
        <Head :title="trans('users.edit.title', { name: user.name })" />

        <LteAppContent
            :title="trans('users.edit.title', { name: user.name })"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('users.index.title'), href: userRoutes.index.url() },
                { label: user.name },
            ]"
        >
            <FormLayout
                :submit-label="trans('users.edit.submit')"
                submit-icon="bi-check-lg"
                :cancel-href="userRoutes.index.url()"
                :processing="form.processing"
                @submit="submit"
            >
                <UserForm
                    v-model:first-name="form.first_name"
                    v-model:last-name="form.last_name"
                    v-model:email="form.email"
                    v-model:role="form.role"
                    :errors="form.errors"
                    :roles="roles"
                    :role-locked="!user.can.change_role"
                />
            </FormLayout>
        </LteAppContent>
    </div>
</template>
