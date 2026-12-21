<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import ServerForm from '@/Components/ServerForm.vue';
import { home } from '@/routes';
import serverRoutes from '@/routes/servers';
import type { ProviderOption, ServerFormFields } from '@/types/servers';

const props = defineProps<{
    providers: ProviderOption[];
    standbyServers: ProviderOption[];
}>();

const form = useForm<ServerFormFields>({
    name: '',
    host: '',
    hosting_provider_id: props.providers[0]?.value,
    ssh_host_key: '',
    hosts_demos: true,
    hosts_staging: false,
    hosts_production: false,
    standby_server_id: null,
    comment: '',
});

function submit(): void {
    form.post(serverRoutes.store.url());
}
</script>

<template>
    <div>
        <Head :title="trans('servers.create.title')" />

        <FormLayout
            :title="trans('servers.create.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('servers.index.title'), href: serverRoutes.index.url() },
                { label: trans('servers.create.title') },
            ]"
            :submit-label="trans('servers.create.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="serverRoutes.index.url()"
            :processing="form.processing"
            @submit="submit"
        >
            <ServerForm
                v-model="form"
                :errors="form.errors"
                :providers="providers"
                :standby-servers="standbyServers"
            />
        </FormLayout>
    </div>
</template>
