<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { Client } from '@/types/clients';

defineProps<{
    cacheMinutes: number;
}>();

const table = ref<{ reload: (resetPaging?: boolean) => void } | null>(null);

// `name`: the column's name for sorting on the server (ClientListRequest). The
// search runs on the server too, over client, address, server and versions.
const columns: ColumnOptions[] = [
    {
        title: trans('clients.fields.client'),
        name: 'name',
        data: 'slug',
        render: { display: '#client' },
    },
    {
        title: trans('clients.fields.production'),
        data: null,
        orderable: false,
        render: { display: '#production' },
    },
    {
        title: trans('clients.fields.server'),
        data: null,
        orderable: false,
        render: { display: '#server' },
    },
    {
        title: trans('clients.fields.deployed'),
        name: 'deployed',
        data: null,
        render: { display: '#deployed' },
    },
    {
        title: trans('clients.fields.release'),
        name: 'release',
        data: null,
        render: { display: '#release' },
    },
    {
        title: trans('clients.fields.repository'),
        data: null,
        orderable: false,
        className: 'text-end',
        render: { display: '#repository' },
    },
];

const refreshing = ref(false);

// The cache is forgotten on the server; the table then reads GitHub again.
function refresh(): void {
    router.post(
        clientRoutes.refresh.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (refreshing.value = true),
            onFinish: () => (refreshing.value = false),
            onSuccess: () => table.value?.reload(),
        },
    );
}

function dateTime(date: string | null): string {
    return date === null
        ? ''
        : new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}

function hostOf(url: string): string {
    return url.replace(/^https?:\/\//, '');
}
</script>

<template>
    <div>
        <Head :title="trans('clients.index.title')" />

        <PageContent
            :title="trans('clients.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title') },
            ]"
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <span
                        v-if="refreshing"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                    {{ trans('clients.index.refresh') }}
                </button>
            </template>

            <p class="text-body-secondary">
                {{ trans('clients.index.intro', { minutes: String(cacheMinutes) }) }}
            </p>

            <DataTable
                ref="table"
                :url="clientRoutes.data.url()"
                :columns="columns"
                :options="{ order: [[0, 'asc']] }"
            >
                <template #client="{ rowData }: { rowData: Client }">
                    <Link :href="clientRoutes.show.url(rowData.slug)" class="fw-semibold">
                        {{ rowData.slug }}
                    </Link>
                    <div v-if="rowData.error" class="text-danger small">{{ rowData.error }}</div>
                </template>

                <template #production="{ rowData }: { rowData: Client }">
                    <a
                        v-if="rowData.production_url"
                        :href="rowData.production_url"
                        target="_blank"
                        rel="noopener"
                    >
                        {{ hostOf(rowData.production_url) }}
                    </a>
                    <span v-else>–</span>
                </template>

                <template #server="{ rowData }: { rowData: Client }">
                    <template v-if="rowData.server">{{ rowData.server.name }}</template>
                    <template v-else-if="rowData.deploy_host">
                        {{ rowData.deploy_host }}
                        <div class="text-body-secondary small">
                            {{ trans('clients.state.unknown_server') }}
                        </div>
                    </template>
                    <span v-else>–</span>
                </template>

                <template #deployed="{ rowData }: { rowData: Client }">
                    <span
                        v-if="rowData.creation"
                        class="badge"
                        :class="rowData.creation.failed ? 'text-bg-danger' : 'text-bg-info'"
                    >
                        {{ trans('clients.creation.badge', { step: rowData.creation.label }) }}
                    </span>
                    <template v-else-if="rowData.deployed">
                        <strong>{{ rowData.deployed.version }}</strong>
                        <div class="text-body-secondary small">
                            {{ dateTime(rowData.deployed.at) }}
                        </div>
                    </template>
                    <span v-else-if="!rowData.error" class="badge text-bg-secondary">
                        {{ trans('clients.state.never_deployed') }}
                    </span>
                </template>

                <template #release="{ rowData }: { rowData: Client }">
                    <template v-if="rowData.release">
                        {{ rowData.release.tag }}
                        <span
                            v-if="rowData.release.newer"
                            class="badge text-bg-warning ms-1"
                            :title="trans('clients.state.newer_title')"
                        >
                            {{ trans('clients.state.newer') }}
                        </span>
                        <div class="text-body-secondary small">
                            {{ dateTime(rowData.release.at) }}
                        </div>
                    </template>
                    <span v-else-if="!rowData.error" class="text-body-secondary">
                        {{ trans('clients.state.no_release') }}
                    </span>
                </template>

                <template #repository="{ rowData }: { rowData: Client }">
                    <a
                        :href="rowData.html_url"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-outline-secondary btn-sm"
                        :aria-label="
                            trans('clients.index.open_repository', { name: rowData.repository })
                        "
                        :title="
                            trans('clients.index.open_repository', { name: rowData.repository })
                        "
                    >
                        <i class="bi bi-github" aria-hidden="true"></i>
                    </a>
                </template>
            </DataTable>
        </PageContent>
    </div>
</template>
