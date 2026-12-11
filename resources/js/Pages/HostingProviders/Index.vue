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
import hostingProviderRoutes from '@/routes/hosting-providers';
import type { HostingProvider } from '@/types/hosting-providers';

defineProps<{
    counts: Record<StatusFilter, number>;
}>();

// Active providers by default; deactivated ones on demand. The server
// filters: the tab is a parameter of the list.
type StatusFilter = 'active' | 'deactivated';
const statusFilter = ref<StatusFilter>('active');
const listParams = computed(() => ({ status: statusFilter.value }));

const table = ref<{ reload: (resetPaging?: boolean) => void } | null>(null);

// `name`: the column's name for sorting on the server (HostingProviderListRequest).
const columns: ColumnOptions[] = [
    {
        title: trans('hosting_providers.fields.name'),
        name: 'name',
        data: 'name',
        render: DataTablesCore.render.text(),
    },
    {
        title: trans('hosting_providers.fields.servers_count'),
        name: 'servers_count',
        data: 'servers_count',
        className: 'text-end',
    },
    {
        title: trans('hosting_providers.index.actions'),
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

// Deactivation is confirmed in a modal first.
const providerToDeactivate = ref<HostingProvider | null>(null);
const confirmOpen = computed({
    get: () => providerToDeactivate.value !== null,
    set: (open: boolean) => {
        if (!open) {
            providerToDeactivate.value = null;
        }
    },
});

function confirmDeactivation(): void {
    if (providerToDeactivate.value) {
        post(hostingProviderRoutes.deactivate.url(providerToDeactivate.value.id));
        providerToDeactivate.value = null;
    }
}
</script>

<template>
    <div>
        <Head :title="trans('hosting_providers.index.title')" />

        <PageContent
            :title="trans('hosting_providers.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('hosting_providers.index.title') },
            ]"
        >
            <template #actions>
                <Link :href="hostingProviderRoutes.create.url()" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    {{ trans('hosting_providers.index.create') }}
                </Link>
            </template>

            <div class="framed-tabs">
                <ul
                    class="nav nav-tabs"
                    role="tablist"
                    :aria-label="trans('hosting_providers.filter.label')"
                >
                    <li
                        v-for="status in ['active', 'deactivated'] as const"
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
                            {{ trans(`hosting_providers.filter.${status}`) }} ({{ counts[status] }})
                        </button>
                    </li>
                </ul>

                <div class="tab-content" role="tabpanel">
                    <DataTable
                        ref="table"
                        :url="hostingProviderRoutes.data.url()"
                        :columns="columns"
                        :params="listParams"
                        :options="{ order: [[0, 'asc']] }"
                    >
                        <template #actions="{ rowData }: { rowData: HostingProvider }">
                            <div class="d-inline-flex gap-1">
                                <IconButton
                                    v-if="rowData.can.update"
                                    icon="bi-pencil"
                                    theme="primary"
                                    :label="trans('hosting_providers.actions.edit')"
                                    :href="hostingProviderRoutes.edit.url(rowData.id)"
                                    @click="visit(hostingProviderRoutes.edit.url(rowData.id))"
                                />
                                <IconButton
                                    v-if="rowData.can.deactivate"
                                    icon="bi-slash-circle"
                                    theme="danger"
                                    :label="trans('hosting_providers.actions.deactivate')"
                                    @click="providerToDeactivate = rowData"
                                />
                                <IconButton
                                    v-if="rowData.can.reactivate"
                                    icon="bi-arrow-counterclockwise"
                                    theme="success"
                                    :label="trans('hosting_providers.actions.reactivate')"
                                    @click="post(hostingProviderRoutes.reactivate.url(rowData.id))"
                                />
                            </div>
                        </template>
                    </DataTable>
                </div>
            </div>
        </PageContent>

        <LteModal
            v-model="confirmOpen"
            :title="trans('hosting_providers.actions.deactivate')"
            theme="danger"
            centered
        >
            <p class="mb-0">
                {{
                    trans('hosting_providers.actions.confirm_deactivate', {
                        name: providerToDeactivate?.name ?? '',
                    })
                }}
            </p>
            <template #footer="{ close }">
                <button type="button" class="btn btn-outline-secondary" @click="close">
                    {{ trans('hosting_providers.actions.cancel') }}
                </button>
                <button type="button" class="btn btn-danger" @click="confirmDeactivation">
                    {{ trans('hosting_providers.actions.deactivate') }}
                </button>
            </template>
        </LteModal>
    </div>
</template>
