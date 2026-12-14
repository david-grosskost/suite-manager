<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import type { ColumnOptions } from 'datatables.net-bs5';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import ServerUsages from '@/Components/ServerUsages.vue';
import serverRoutes from '@/routes/servers';
import type { Server } from '@/types/servers';

// The servers rented from a provider, in service and retired: the rows are
// asked to the server when this component appears. Each name leads to the
// server's page.
const props = defineProps<{
    providerId: number;
}>();

const listParams = computed(() => ({ hosting_provider_id: String(props.providerId) }));

const columns: ColumnOptions[] = [
    {
        // Name, with the address under it.
        title: trans('servers.fields.name'),
        name: 'name',
        data: 'name',
        render: { display: '#name' },
    },
    {
        title: trans('servers.fields.hosts'),
        data: null,
        orderable: false,
        render: { display: '#hosts' },
    },
    {
        title: trans('servers.fields.status'),
        data: null,
        orderable: false,
        render: { display: '#status' },
    },
];

function visit(url: string): void {
    router.visit(url);
}
</script>

<template>
    <DataTable
        :url="serverRoutes.data.url()"
        :columns="columns"
        :params="listParams"
        :options="{ order: [[0, 'asc']] }"
    >
        <template #name="{ rowData }: { rowData: Server }">
            <a
                :href="serverRoutes.edit.url(rowData.id)"
                class="fw-bold"
                @click.exact.prevent="visit(serverRoutes.edit.url(rowData.id))"
            >
                {{ rowData.name }}
            </a>
            <div class="text-body-secondary small">{{ rowData.host }}</div>
        </template>

        <template #hosts="{ rowData }: { rowData: Server }">
            <ServerUsages :server="rowData" />
        </template>

        <template #status="{ rowData }: { rowData: Server }">
            <span :class="`badge text-bg-${rowData.is_active ? 'success' : 'secondary'}`">
                {{ trans(`servers.status.${rowData.is_active ? 'active' : 'retired'}`) }}
            </span>
        </template>
    </DataTable>
</template>
