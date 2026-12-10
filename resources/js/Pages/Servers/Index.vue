<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import IconButton from '@/Components/IconButton.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import serverRoutes from '@/routes/servers';
import { hostingFlags, type Server } from '@/types/servers';

defineProps<{
    counts: Record<StatusFilter, number>;
}>();

// Servers in service by default; retired ones on demand. The server filters:
// the tab is a parameter of the list.
type StatusFilter = 'active' | 'retired';
const statusFilter = ref<StatusFilter>('active');
const listParams = computed(() => ({ status: statusFilter.value }));

const table = ref<{ reload: (resetPaging?: boolean) => void } | null>(null);

// `name`: the column's name for sorting on the server (ServerListRequest). The
// search runs on the server too, over name, address and provider.
const columns: ColumnOptions[] = [
    {
        // Name, with the address under it.
        title: trans('servers.fields.name'),
        name: 'name',
        data: 'name',
        render: { display: '#name' },
    },
    {
        title: trans('servers.fields.provider'),
        name: 'provider',
        data: 'hosting_provider.name',
        render: DataTablesCore.render.text(),
    },
    {
        title: trans('servers.fields.hosts'),
        data: null,
        orderable: false,
        render: { display: '#hosts' },
    },
    {
        title: trans('servers.index.actions'),
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: { display: '#actions' },
    },
];

function visit(url: string): void {
    router.visit(url);
}

// The page's counts come back with the answer; the rows are asked again.
function post(url: string): void {
    router.post(url, {}, { preserveScroll: true, onSuccess: () => table.value?.reload() });
}

// Retiring is confirmed in a modal first.
const serverToRetire = ref<Server | null>(null);
const confirmOpen = computed({
    get: () => serverToRetire.value !== null,
    set: (open: boolean) => {
        if (!open) {
            serverToRetire.value = null;
        }
    },
});

function confirmRetirement(): void {
    if (serverToRetire.value) {
        post(serverRoutes.retire.url(serverToRetire.value.id));
        serverToRetire.value = null;
    }
}
</script>

<template>
    <div>
        <Head :title="trans('servers.index.title')" />

        <PageContent
            :title="trans('servers.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('servers.index.title') },
            ]"
        >
            <template #actions>
                <Link :href="serverRoutes.create.url()" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    {{ trans('servers.index.create') }}
                </Link>
            </template>

            <div class="framed-tabs">
                <ul class="nav nav-tabs" role="tablist" :aria-label="trans('servers.filter.label')">
                    <li
                        v-for="status in ['active', 'retired'] as const"
                        :key="status"
                        class="nav-item"
                        role="presentation"
                    >
                        <button
                            type="button"
                            class="nav-link"
                            :class="{ active: statusFilter === status }"
                            role="tab"
                            :aria-selected="statusFilter === status"
                            @click="statusFilter = status"
                        >
                            {{ trans(`servers.filter.${status}`) }} ({{ counts[status] }})
                        </button>
                    </li>
                </ul>

                <div class="tab-content" role="tabpanel">
                    <DataTable
                        ref="table"
                        :url="serverRoutes.data.url()"
                        :columns="columns"
                        :params="listParams"
                        :options="{ order: [[0, 'asc']] }"
                    >
                        <template #name="{ rowData }: { rowData: Server }">
                            <strong>{{ rowData.name }}</strong>
                            <div class="text-body-secondary small">{{ rowData.host }}</div>
                        </template>

                        <template #hosts="{ rowData }: { rowData: Server }">
                            <template v-for="flag in hostingFlags" :key="flag">
                                <span
                                    v-if="rowData[flag]"
                                    class="badge rounded-pill text-bg-light border me-1"
                                >
                                    {{ trans(`servers.fields.${flag}`) }}
                                </span>
                            </template>
                            <span
                                v-if="!hostingFlags.some((flag) => rowData[flag])"
                                class="text-body-secondary"
                            >
                                {{ trans('servers.index.hosts_nothing') }}
                            </span>
                        </template>

                        <template #actions="{ rowData }: { rowData: Server }">
                            <div class="d-inline-flex gap-1">
                                <IconButton
                                    v-if="rowData.can.update"
                                    icon="bi-pencil"
                                    theme="primary"
                                    :label="trans('servers.actions.edit')"
                                    :href="serverRoutes.edit.url(rowData.id)"
                                    @click="visit(serverRoutes.edit.url(rowData.id))"
                                />
                                <IconButton
                                    v-if="rowData.can.retire"
                                    icon="bi-archive"
                                    theme="danger"
                                    :label="trans('servers.actions.retire')"
                                    @click="serverToRetire = rowData"
                                />
                                <IconButton
                                    v-if="rowData.can.reactivate"
                                    icon="bi-arrow-counterclockwise"
                                    theme="success"
                                    :label="trans('servers.actions.reactivate')"
                                    @click="post(serverRoutes.reactivate.url(rowData.id))"
                                />
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>
        </PageContent>

        <LteModal
            v-model="confirmOpen"
            :title="trans('servers.actions.retire')"
            theme="danger"
            centered
        >
            <p class="mb-0">
                {{ trans('servers.actions.confirm_retire', { name: serverToRetire?.name ?? '' }) }}
            </p>
            <template #footer="{ close }">
                <button type="button" class="btn btn-outline-secondary" @click="close">
                    {{ trans('servers.actions.cancel') }}
                </button>
                <button type="button" class="btn btn-danger" @click="confirmRetirement">
                    {{ trans('servers.actions.retire') }}
                </button>
            </template>
        </LteModal>
    </div>
</template>
