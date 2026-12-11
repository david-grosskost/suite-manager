<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import HostingProviderForm from '@/Components/HostingProviderForm.vue';
import { home } from '@/routes';
import hostingProviderRoutes from '@/routes/hosting-providers';

const form = useForm({
    name: '',
});

function submit(): void {
    form.post(hostingProviderRoutes.store.url());
}
</script>

<template>
    <div>
        <Head :title="trans('hosting_providers.create.title')" />

        <FormLayout
            :title="trans('hosting_providers.create.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                {
                    label: trans('hosting_providers.index.title'),
                    href: hostingProviderRoutes.index.url(),
                },
                { label: trans('hosting_providers.create.title') },
            ]"
            :submit-label="trans('hosting_providers.create.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="hostingProviderRoutes.index.url()"
            :processing="form.processing"
            @submit="submit"
        >
            <HostingProviderForm v-model:name="form.name" :errors="form.errors" />
        </FormLayout>
    </div>
</template>
