<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { Client, ClientRetirement } from '@/types/clients';

const props = defineProps<{
    // When the last full reading of GitHub ended (null: never).
    refreshedAt: string | null;
    // A reading runs in the background.
    refreshing: boolean;
    // « Retirer le client »: the latest ones (clients.retire only), kept as their trace.
    retirements: ClientRetirement[];
}>();

function retiredOn(date: string | null): string {
    return date ? new Date(date).toLocaleDateString('fr-FR') : '';
}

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
        title: trans('clients.fields.version'),
        name: 'deployed',
        data: null,
        render: { display: '#version' },
    },
    {
        title: trans('clients.fields.security'),
        data: null,
        orderable: false,
        render: { display: '#security' },
    },
    {
        title: trans('clients.fields.repository'),
        data: null,
        orderable: false,
        className: 'text-end',
        render: { display: '#repository' },
    },
];

// The list reads the database only; a reading of GitHub runs in the
// background, followed here until it ends, then the table is read again.
const sending = ref(false);
const busy = computed(() => props.refreshing || sending.value);

const { start, stop } = usePoll(
    3000,
    { only: ['refreshing', 'refreshedAt'] },
    { autoStart: props.refreshing },
);
watch(
    () => props.refreshing,
    (isRefreshing, wasRefreshing) => {
        if (isRefreshing) {
            start();
        } else {
            stop();

            if (wasRefreshing) {
                table.value?.reload();
            }
        }
    },
);

function refresh(): void {
    router.post(
        clientRoutes.refresh.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}

// The light always goes with its text: never the colour alone.
const securityLight = {
    never: { theme: 'secondary', icon: 'bi-shield' },
    running: { theme: 'info', icon: 'bi-hourglass-split' },
    clean: { theme: 'success', icon: 'bi-shield-check' },
    critical: { theme: 'danger', icon: 'bi-shield-exclamation' },
    failed: { theme: 'secondary', icon: 'bi-shield-slash' },
    lost: { theme: 'secondary', icon: 'bi-shield-slash' },
};

function dateTime(date: string | null): string {
    return date === null
        ? ''
        : new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}

function hostOf(url: string): string {
    return url.replace(/^https?:\/\//, '');
}

// A version not yet in production: newer than the one deployed, or any
// release of a production never deployed.
function available(client: Client): string | null {
    if (client.release === null) {
        return null;
    }

    return client.release.newer || client.deployed === null ? client.release.tag : null;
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
                <button type="button" class="btn btn-primary" :disabled="busy" @click="refresh">
                    <span
                        v-if="busy"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                    {{ trans(busy ? 'clients.index.refreshing' : 'clients.index.refresh') }}
                </button>
            </template>

            <p class="text-body-secondary mb-1">{{ trans('clients.index.intro') }}</p>
            <p class="small text-body-secondary" role="status">
                <template v-if="refreshedAt">
                    {{ trans('clients.index.refreshed_at', { date: dateTime(refreshedAt) }) }}
                </template>
                <template v-else>{{ trans('clients.index.never_refreshed') }}</template>
                <template v-if="refreshing"> · {{ trans('clients.index.refreshing') }}</template>
            </p>

            <DataTable
                ref="table"
                :url="clientRoutes.data.url()"
                :columns="columns"
                :options="{ order: [[0, 'asc']] }"
            >
                <template #client="{ rowData }: { rowData: Client }">
                    <Link :href="clientRoutes.show.url(rowData.slug)" class="fw-semibold">
                        {{ rowData.name }}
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

                <template #version="{ rowData }: { rowData: Client }">
                    <span
                        v-if="rowData.creation"
                        class="badge"
                        :class="rowData.creation.failed ? 'text-bg-danger' : 'text-bg-info'"
                    >
                        {{ trans('clients.creation.badge', { step: rowData.creation.label }) }}
                    </span>
                    <template v-else>
                        <template v-if="rowData.deployed">
                            <strong>{{ rowData.deployed.version }}</strong>
                            <span class="text-body-secondary small ms-1">
                                {{ dateTime(rowData.deployed.at) }}
                            </span>
                        </template>
                        <span v-else-if="!rowData.error" class="badge text-bg-secondary">
                            {{ trans('clients.state.never_deployed') }}
                        </span>
                        <div
                            v-if="available(rowData)"
                            class="small fst-italic"
                            :title="trans('clients.state.available_title')"
                        >
                            {{
                                trans('clients.state.available', { tag: available(rowData) ?? '' })
                            }}
                        </div>
                    </template>
                </template>

                <template #security="{ rowData }: { rowData: Client }">
                    <template v-if="rowData.security">
                        <span
                            :class="`badge text-bg-${securityLight[rowData.security.state].theme}`"
                        >
                            <i
                                :class="`bi ${securityLight[rowData.security.state].icon} me-1`"
                                aria-hidden="true"
                            ></i>
                            {{ rowData.security.label }}
                        </span>
                        <div v-if="rowData.security.former" class="small text-body-secondary">
                            {{ rowData.security.former }}
                        </div>
                    </template>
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

            <div v-if="retirements.length" class="card mt-3">
                <div class="card-header">
                    <h2 class="card-title h6 mb-0">
                        <i class="bi bi-trash3 me-1" aria-hidden="true"></i>
                        {{ trans('clients.retire.list_title') }}
                    </h2>
                </div>
                <ul class="list-group list-group-flush">
                    <li
                        v-for="retirement in retirements"
                        :key="retirement.id"
                        class="list-group-item"
                    >
                        <template v-if="retirement.state === 'done'">
                            {{
                                trans('clients.retire.list_line', {
                                    name: retirement.name,
                                    date: retiredOn(retirement.finished_at),
                                    by: retirement.launched_by,
                                })
                            }}
                        </template>
                        <template v-else-if="retirement.state === 'abandoned'">
                            {{
                                trans('clients.retire.list_abandoned', {
                                    name: retirement.name,
                                    date: retiredOn(retirement.finished_at),
                                })
                            }}
                        </template>
                        <Link v-else :href="clientRoutes.retirements.show.url(retirement.id)">
                            {{
                                trans('clients.retire.list_running', {
                                    name: retirement.name,
                                    date: retiredOn(retirement.created_at),
                                    by: retirement.launched_by,
                                })
                            }}
                        </Link>
                        <ul
                            v-if="retirement.state === 'done' && retirement.manual.length"
                            class="small mb-0"
                        >
                            <li v-for="item in retirement.manual" :key="item.key">
                                {{ item.text }}
                                <a :href="item.url" target="_blank" rel="noopener">{{
                                    item.url
                                }}</a>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </PageContent>
    </div>
</template>
