<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { LteCard } from '@adminlte/vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import DataTable from '@/Components/DataTable.vue';
import EditButton from '@/Components/EditButton.vue';
import PageContent from '@/Components/PageContent.vue';
import RemoveButton from '@/Components/RemoveButton.vue';
import ServerReachability from '@/Components/ServerReachability.vue';
import ServerUsages from '@/Components/ServerUsages.vue';
import { home } from '@/routes';
import serverRoutes from '@/routes/servers';
import type { Server } from '@/types/servers';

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
        title: trans('servers.reachability.label'),
        data: null,
        orderable: false,
        render: { display: '#reachability' },
    },
    {
        title: trans('servers.index.actions'),
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: { display: '#actions' },
    },
];

// Deleting is confirmed in a modal first. The button is disabled while
// something is installed on the server (its tooltip says what); the server
// refuses it too.
const serverToDelete = ref<Server | null>(null);

function confirmDeletion(): void {
    if (serverToDelete.value) {
        router.delete(serverRoutes.destroy.url(serverToDelete.value.id), {
            preserveScroll: true,
            onFinish: () => table.value?.reload(),
        });
        serverToDelete.value = null;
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

            <LteCard>
                <DataTable
                    ref="table"
                    :url="serverRoutes.data.url()"
                    :columns="columns"
                    :options="{ order: [[0, 'asc']] }"
                >
                    <template #name="{ rowData }: { rowData: Server }">
                        <strong>{{ rowData.name }}</strong>
                        <div class="text-body-secondary small">{{ rowData.host }}</div>
                    </template>

                    <template #hosts="{ rowData }: { rowData: Server }">
                        <ServerUsages :server="rowData" />
                    </template>

                    <template #reachability="{ rowData }: { rowData: Server }">
                        <ServerReachability :server="rowData" />
                    </template>

                    <template #actions="{ rowData }: { rowData: Server }">
                        <div class="d-inline-flex gap-1">
                            <EditButton
                                v-if="rowData.can.update"
                                :href="serverRoutes.edit.url(rowData.id)"
                            />
                            <RemoveButton
                                v-if="rowData.can.delete"
                                action="delete"
                                :disabled-reason="rowData.delete_blocked_by"
                                @click="serverToDelete = rowData"
                            />
                        </div>
                    </template>
                </DataTable>
            </LteCard>
        </PageContent>

        <ConfirmModal
            :open="serverToDelete !== null"
            :title="trans('servers.confirm.title', { name: serverToDelete?.name ?? '' })"
            :text="trans('servers.confirm.text')"
            @close="serverToDelete = null"
            @confirm="confirmDeletion"
        />
    </div>
</template>
