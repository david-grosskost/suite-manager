<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import HostingProviderForm from '@/Components/HostingProviderForm.vue';
import { home } from '@/routes';
import hostingProviderRoutes from '@/routes/hosting-providers';
import type { HostingProvider } from '@/types/hosting-providers';

const props = defineProps<{
    provider: HostingProvider;
}>();

const form = useForm({
    name: props.provider.name,
});

function submit(): void {
    form.put(hostingProviderRoutes.update.url(props.provider.id));
}
</script>

<template>
    <div>
        <Head :title="trans('hosting_providers.edit.title', { name: provider.name })" />

        <FormLayout
            :title="trans('hosting_providers.edit.title', { name: provider.name })"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                {
                    label: trans('hosting_providers.index.title'),
                    href: hostingProviderRoutes.index.url(),
                },
                { label: provider.name },
            ]"
            :submit-label="trans('hosting_providers.edit.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="hostingProviderRoutes.index.url()"
            :processing="form.processing"
            @submit="submit"
        >
            <HostingProviderForm v-model:name="form.name" :errors="form.errors" />
        </FormLayout>
    </div>
</template>
