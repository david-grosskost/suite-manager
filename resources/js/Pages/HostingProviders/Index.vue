<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import DataTable from '@/Components/DataTable.vue';
import EditButton from '@/Components/EditButton.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import hostingProviderRoutes from '@/routes/hosting-providers';
import type { HostingProvider } from '@/types/hosting-providers';

defineProps<{
    count: number;
}>();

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

            <!-- One tab only, like the other lists. -->
            <div class="framed-tabs">
                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button
                            type="button"
                            class="nav-link active"
                            role="tab"
                            aria-selected="true"
                        >
                            {{ trans('hosting_providers.index.title') }} ({{ count }})
                        </button>
                    </li>
                </ul>

                <div class="tab-content" role="tabpanel">
                    <DataTable
                        :url="hostingProviderRoutes.data.url()"
                        :columns="columns"
                        :options="{ order: [[0, 'asc']] }"
                    >
                        <template #actions="{ rowData }: { rowData: HostingProvider }">
                            <EditButton
                                v-if="rowData.can.update"
                                :href="hostingProviderRoutes.edit.url(rowData.id)"
                            />
                        </template>
                    </DataTable>
                </div>
            </div>
        </PageContent>
    </div>
</template>
