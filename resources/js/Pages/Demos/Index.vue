<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import DeleteDemoModal from '@/Components/DeleteDemoModal.vue';
import ForgetDemoModal from '@/Components/ForgetDemoModal.vue';
import IconButton from '@/Components/IconButton.vue';
import PageContent from '@/Components/PageContent.vue';
import RemoveButton from '@/Components/RemoveButton.vue';
import { home } from '@/routes';
import demoRoutes from '@/routes/demos';
import { type Demo, demoStatusTheme } from '@/types/demos';

const props = defineProps<{
    // Demos being created, configured or deleted, among those listed.
    inProgress: number;
}>();

const page = usePage();
const table = ref<{ reload: (resetPaging?: boolean) => void } | null>(null);

// The rows are asked again only when a creation or a deletion starts or ends: reloading them
// at each reading would make the list blink.
usePoll(5000, { only: ['inProgress'] }, { mode: 'rest' });
watch(
    () => props.inProgress,
    () => table.value?.reload(),
);

// `name`: the column's name for sorting on the server (DemoListRequest).
const columns: ColumnOptions[] = [
    {
        // Client, with the address under it.
        title: trans('demos.index.client'),
        name: 'client',
        data: 'client_name',
        render: { display: '#client' },
    },
    {
        title: trans('demos.fields.server'),
        name: 'server',
        data: 'server',
        render: DataTablesCore.render.text(),
    },
    {
        title: trans('demos.index.created_at'),
        name: 'created_at',
        data: 'created_at',
        render: (date: string) =>
            new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }),
    },
    {
        // With « mise à jour disponible » when a newer one is out.
        title: trans('demos.index.version'),
        data: 'core_version',
        orderable: false,
        render: { display: '#version' },
    },
    {
        title: trans('demos.index.status'),
        name: 'status',
        data: 'status',
        render: { display: '#status' },
    },
    {
        title: trans('demos.index.actions'),
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: { display: '#actions' },
    },
];

// Deleting, or taking a missing demo off the list, is confirmed in a modal first.
const demoToDelete = ref<Demo | null>(null);
const demoToForget = ref<Demo | null>(null);

// The table's cells live outside the Inertia application: plain links there,
// turned into Inertia visits.
function visit(url: string): void {
    router.visit(url);
}
</script>

<template>
    <div>
        <Head :title="trans('demos.index.title')" />

        <PageContent
            :title="trans('demos.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('demos.index.title') },
            ]"
        >
            <template #actions>
                <Link
                    v-if="page.props.auth.can.create_demos"
                    :href="demoRoutes.create.url()"
                    class="btn btn-primary"
                >
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
                    {{ trans('demos.create.title') }}
                </Link>
            </template>

            <LteCard>
                <DataTable
                    ref="table"
                    :url="demoRoutes.data.url()"
                    :columns="columns"
                    :options="{ order: [[2, 'desc']] }"
                >
                    <template #client="{ rowData }: { rowData: Demo }">
                        <a
                            :href="demoRoutes.show.url(rowData.id)"
                            class="fw-bold"
                            @click.exact.prevent="visit(demoRoutes.show.url(rowData.id))"
                        >
                            {{ rowData.client_name }}
                        </a>
                        <div class="text-body-secondary small">{{ rowData.host }}</div>
                    </template>

                    <template #version="{ rowData }: { rowData: Demo }">
                        <span v-if="rowData.core_version" class="text-nowrap">
                            v{{ rowData.core_version }}
                            <span
                                v-if="rowData.available_version"
                                class="badge text-bg-info ms-1"
                                :title="
                                    trans('demos.update.available_to', {
                                        version: rowData.available_version,
                                    })
                                "
                            >
                                {{ trans('demos.update.available') }}
                            </span>
                        </span>
                    </template>

                    <template #status="{ rowData }: { rowData: Demo }">
                        <span :class="`badge text-bg-${demoStatusTheme[rowData.status]}`">
                            {{ trans(`demos.status.${rowData.status}`) }}
                        </span>
                        <span v-if="rowData.promoted_at" class="badge text-bg-primary ms-1">
                            {{ trans('demos.promoted') }}
                        </span>
                    </template>

                    <template #actions="{ rowData }: { rowData: Demo }">
                        <div class="d-inline-flex gap-1">
                            <IconButton
                                icon="bi-eye"
                                theme="primary"
                                :label="trans('demos.index.follow')"
                                :href="demoRoutes.show.url(rowData.id)"
                                @click="visit(demoRoutes.show.url(rowData.id))"
                            />
                            <RemoveButton
                                v-if="rowData.can.delete"
                                action="delete"
                                :label="
                                    rowData.failure === 'deletion'
                                        ? trans('demos.delete.retry')
                                        : undefined
                                "
                                @click="demoToDelete = rowData"
                            />
                            <RemoveButton
                                v-if="rowData.can.forget"
                                action="delete"
                                :label="trans('demos.show.forget')"
                                @click="demoToForget = rowData"
                            />
                        </div>
                    </template>
                </DataTable>
            </LteCard>
        </PageContent>

        <DeleteDemoModal v-model="demoToDelete" />
        <ForgetDemoModal v-model="demoToForget" />
    </div>
</template>
