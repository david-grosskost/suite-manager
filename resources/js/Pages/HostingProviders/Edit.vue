<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import HostingProviderForm from '@/Components/HostingProviderForm.vue';
import HostingProviderServers from '@/Components/HostingProviderServers.vue';
import { home } from '@/routes';
import hostingProviderRoutes from '@/routes/hosting-providers';
import type { HostingProvider } from '@/types/hosting-providers';

const props = defineProps<{
    provider: HostingProvider;
}>();

const form = useForm({
    name: props.provider.name,
});

// The servers are asked only when their tab is opened, then kept.
const tab = ref('general');
const serversRequested = ref(false);
watch(tab, (id) => {
    if (id === 'servers') {
        serversRequested.value = true;
    }
});

function submit(): void {
    form.put(hostingProviderRoutes.update.url(props.provider.id));
}
</script>

<template>
    <div>
        <Head :title="trans('hosting_providers.edit.title', { name: provider.name })" />

        <FormLayout
            v-model:tab="tab"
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
            :read-only="tab === 'servers'"
            @submit="submit"
        >
            <HostingProviderForm v-model:name="form.name" :errors="form.errors" />

            <FormTab
                id="servers"
                :title="
                    trans('hosting_providers.edit.servers_tab', {
                        count: String(provider.servers_count ?? 0),
                    })
                "
                icon="bi-hdd-stack"
            >
                <div class="col-12">
                    <HostingProviderServers v-if="serversRequested" :provider-id="provider.id" />
                </div>
            </FormTab>
        </FormLayout>
    </div>
</template>
