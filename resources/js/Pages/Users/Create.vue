<script setup lang="ts">
import { LteAppContent, LteButton, LteCard } from '@adminlte/vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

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
            <div class="row">
                <div class="col-lg-6">
                    <LteCard :title="trans('users.create.title')" theme="primary" variant="outline">
                        <form novalidate @submit.prevent="submit">
                            <p class="text-body-secondary">{{ trans('users.create.intro') }}</p>

                            <UserForm
                                v-model:first-name="form.first_name"
                                v-model:last-name="form.last_name"
                                v-model:email="form.email"
                                v-model:role="form.role"
                                :errors="form.errors"
                                :roles="roles"
                            />

                            <div class="d-flex gap-2">
                                <LteButton
                                    type="submit"
                                    theme="primary"
                                    :disabled="form.processing"
                                >
                                    {{ trans('users.create.submit') }}
                                </LteButton>
                                <Link
                                    :href="userRoutes.index.url()"
                                    class="btn btn-outline-secondary"
                                >
                                    {{ trans('users.actions.cancel') }}
                                </Link>
                            </div>
                        </form>
                    </LteCard>
                </div>
            </div>
        </LteAppContent>
    </div>
</template>
