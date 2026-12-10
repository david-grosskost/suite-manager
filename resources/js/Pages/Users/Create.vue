<script setup lang="ts">
import { LteAppContent } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import UserForm from '@/Components/UserForm.vue';
import { home } from '@/routes';
import userRoutes from '@/routes/users';
import type { Option } from '@/types/users';

const props = defineProps<{
    roles: Option[];
}>();

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    role: props.roles.find((role) => role.value === 'salesperson')?.value ?? '',
});

function submit(): void {
    form.post(userRoutes.store.url());
}
</script>

<template>
    <div>
        <Head :title="trans('users.create.title')" />

        <LteAppContent
            :title="trans('users.create.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('users.index.title'), href: userRoutes.index.url() },
                { label: trans('users.create.title') },
            ]"
        >
            <FormLayout
                :submit-label="trans('users.create.submit')"
                submit-icon="bi-envelope"
                :cancel-href="userRoutes.index.url()"
                :processing="form.processing"
                @submit="submit"
            >
                <template #intro>{{ trans('users.create.intro') }}</template>

                <UserForm
                    v-model:first-name="form.first_name"
                    v-model:last-name="form.last_name"
                    v-model:email="form.email"
                    v-model:role="form.role"
                    :errors="form.errors"
                    :roles="roles"
                />
            </FormLayout>
        </LteAppContent>
    </div>
</template>
