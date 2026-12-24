<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormLayout from '@/Components/FormLayout.vue';
import ServerBackupsTab from '@/Components/ServerBackupsTab.vue';
import ServerForm from '@/Components/ServerForm.vue';
import ServerInstallationsTab from '@/Components/ServerInstallationsTab.vue';
import { home } from '@/routes';
import serverRoutes from '@/routes/servers';
import type {
    ProviderOption,
    Server,
    ServerFormFields,
    ServerInstallations,
} from '@/types/servers';
import type { ServerBackups, ServerLight } from '@/types/monitoring';

const props = defineProps<{
    server: Server;
    providers: ProviderOption[];
    /** The name of the one chosen in Hébergement › Configuration. */
    standbyServer: string | null;
    /** Null without monitoring.view. */
    monitoring: ServerLight | null;
    /** Null without monitoring.view. */
    backups: ServerBackups | null;
    /** Deferred: read after the page (GitHub). */
    installations?: ServerInstallations;
}>();

const form = useForm<ServerFormFields>({
    name: props.server.name,
    host: props.server.host,
    hosting_provider_id: props.server.hosting_provider.id,
    ssh_host_key: props.server.ssh_host_key,
    hosts_demos: props.server.hosts_demos,
    hosts_staging: props.server.hosts_staging,
    hosts_production: props.server.hosts_production,
    comment: props.server.comment ?? '',
});

function submit(): void {
    form.put(serverRoutes.update.url(props.server.id));
}
</script>

<template>
    <div>
        <Head :title="trans('servers.edit.title', { name: server.name })" />

        <FormLayout
            :title="trans('servers.edit.title', { name: server.name })"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('servers.index.title'), href: serverRoutes.index.url() },
                { label: server.name },
            ]"
            :submit-label="trans('servers.edit.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="serverRoutes.index.url()"
            :processing="form.processing"
            @submit="submit"
        >
            <ServerForm
                v-model="form"
                :errors="form.errors"
                :providers="providers"
                :standby-server="standbyServer"
                :server="server"
                :monitoring="monitoring"
            />
            <ServerInstallationsTab :installations="installations" />
            <ServerBackupsTab v-if="backups" :backups="backups" />
        </FormLayout>
    </div>
</template>
