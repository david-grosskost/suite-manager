<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { LteCard, LteModal } from '@adminlte/vue';
import { Head, Link, router, useHttp } from '@inertiajs/vue3';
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

// Deleting is confirmed in a modal first. The server then checks that no
// project is installed on it (read in GitHub, a few seconds) while a second
// modal waits; its answer shows as a toast, and the list is read again.
const serverToDelete = ref<Server | null>(null);
const deleting = ref(false);

// Open for half a second at least: a modal closed while it opens stays on screen.
const MODAL_MINIMUM_MS = 500;

const http = useHttp<Record<string, never>, { deleted: boolean; message: string }>();

async function confirmDeletion(): Promise<void> {
    const server = serverToDelete.value;
    if (!server || deleting.value) {
        return;
    }

    serverToDelete.value = null;
    deleting.value = true;
    const minimum = new Promise((resolve) => setTimeout(resolve, MODAL_MINIMUM_MS));

    try {
        const [result] = await Promise.all([
            http.delete(serverRoutes.destroy.url(server.id)),
            minimum,
        ]);
        router.flash(() =>
            result.deleted ? { success: result.message } : { error: result.message },
        );
    } catch {
        await minimum;
        router.flash(() => ({ error: trans('servers.flash.delete_failed') }));
    } finally {
        deleting.value = false;
        table.value?.reload();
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

        <!-- While the server is deleted: nothing to click, it closes by itself. -->
        <LteModal
            :model-value="deleting"
            :title="trans('servers.confirm.deleting')"
            static-backdrop
            centered
        >
            <template #header>
                <span class="spinner-border text-danger mx-auto" aria-hidden="true"></span>
            </template>
            <div class="text-center px-2 pb-3">
                <h2 class="h4 mb-2">{{ trans('servers.confirm.deleting') }}</h2>
                <p class="mb-0 text-body-secondary">{{ trans('servers.confirm.deleting_text') }}</p>
            </div>
        </LteModal>
    </div>
</template>
