<script setup lang="ts">
import { LteCard, LteInput, LteSelect } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import demoRoutes from '@/routes/demos';
import type { CreationDemo, CreationServer } from '@/types/clients';

const props = defineProps<{
    demo: CreationDemo;
    productionServers: CreationServer[];
    stagingServers: CreationServer[];
    repositoryPrefix: string;
}>();

// The production on the demo's server when it hosts productions and answers.
const defaultProduction =
    props.productionServers.find(
        (server) => server.id === props.demo.server_id && !server.unreachable,
    ) ?? props.productionServers.find((server) => !server.unreachable);

const form = useForm<{ name: string; production_server_id: string; staging_server_id: string }>({
    name: props.demo.client_name,
    production_server_id: defaultProduction ? String(defaultProduction.id) : '',
    staging_server_id: props.stagingServers[0] ? String(props.stagingServers[0].id) : '',
});

const productionOptions = computed(() =>
    props.productionServers.map((server) => ({
        value: String(server.id),
        label: server.unreachable
            ? trans('clients.creation.unreachable_option', { name: server.name })
            : `${server.name} (${server.host})`,
        disabled: server.unreachable,
    })),
);
const stagingOptions = computed(() =>
    props.stagingServers.map((server) => ({
        value: String(server.id),
        label: `${server.name} (${server.host})`,
    })),
);

// An idea of the slug: the server computes the real one (accents, demo- prefix).
const slugPreview = computed(() =>
    form.name
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .replace(/^demo-/, ''),
);

const confirming = ref(false);

function start(): void {
    form.post(clientRoutes.store.url(props.demo.id), {
        onFinish: () => (confirming.value = false),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.creation.title')" />

        <FormLayout
            :title="trans('clients.creation.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('demos.index.title'), href: demoRoutes.index.url() },
                { label: demo.client_name, href: demoRoutes.show.url(demo.id) },
                { label: trans('clients.creation.title') },
            ]"
            :submit-label="trans('clients.creation.submit')"
            submit-icon="bi-rocket-takeoff"
            :cancel-href="demoRoutes.show.url(demo.id)"
            :processing="form.processing"
            @submit="confirming = true"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.creation.client')"
                        icon="bi-building"
                        class="h-100"
                    >
                        <p class="text-body-secondary">
                            {{ trans('clients.creation.help', { demo: demo.name }) }}
                        </p>
                        <LteInput
                            id="name"
                            v-model="form.name"
                            :label="trans('clients.creation.fields.name')"
                            :error="form.errors.name"
                            autocomplete="off"
                            required
                        />
                        <p class="form-text">
                            {{ trans('clients.creation.repository_preview') }}
                            <code>{{ repositoryPrefix }}{{ slugPreview }}</code>
                        </p>
                    </LteCard>
                </div>
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.creation.servers')"
                        icon="bi-hdd-network"
                        class="h-100"
                    >
                        <LteSelect
                            id="production_server_id"
                            v-model="form.production_server_id"
                            :label="trans('clients.creation.fields.production_server')"
                            :options="productionOptions"
                            :error="form.errors.production_server_id"
                            required
                        />
                        <LteSelect
                            id="staging_server_id"
                            v-model="form.staging_server_id"
                            :label="trans('clients.creation.fields.staging_server')"
                            :options="stagingOptions"
                            :error="form.errors.staging_server_id"
                            required
                        />
                        <p class="form-text">{{ trans('clients.creation.servers_help') }}</p>
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>

        <ConfirmModal
            :open="confirming"
            :title="trans('clients.creation.confirm_title', { client: form.name })"
            :text="trans('clients.creation.confirm_text')"
            :processing="form.processing"
            @close="confirming = false"
            @confirm="start"
        />
    </div>
</template>
