<script setup lang="ts">
import 'datatables.net-bs5/css/dataTables.bootstrap5.css';

import type {
    AjaxCallback,
    AjaxData,
    AjaxResponse,
    Api,
    ColumnOptions,
    Config,
} from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import DataTableVue from 'datatables.net-vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, shallowRef, watch } from 'vue';

// Every list of the suite-manager: DataTables with Bootstrap 5 styling and the
// French texts of lang/fr. Rows come page by page from the server (url, a route
// answered by an App\Http\Requests\DataTableRequest): sorting, search and
// pages run there. Columns sent for sorting need a `name` known by the server;
// `params` are the list's own filters (the table reloads when they change).
// Badges and buttons go in slots named after the column: render: { display: '#actions' }.
DataTableVue.use(DataTablesCore);

const props = defineProps<{
    url: string;
    columns: ColumnOptions[];
    params?: Record<string, string>;
    options?: Config;
}>();

// Shallow: the DataTables API must not be turned into a reactive object.
const table = shallowRef<{ dt: Api | undefined } | null>(null);
const failed = ref(false);

// While the server answers, the wrapper has already emptied the slot cells
// (name, badges, buttons) but not the plain ones: the rows are hidden as a
// whole until the new page is drawn, under DataTables' "Chargement…".
const loading = ref(false);

function onProcessing(...args: unknown[]): void {
    loading.value = args[2] === true;
}

// Only what the server reads: page, search, sorting by column name, filters.
function query(data: AjaxData): URLSearchParams {
    const search = new URLSearchParams({
        draw: String(data.draw ?? 0),
        start: String(data.start ?? 0),
        length: String(data.length ?? 25),
        search: data.search?.value ?? '',
        ...props.params,
    });

    (data.order ?? []).forEach((order, index) => {
        const name = data.columns?.[order.column]?.name;
        if (name) {
            search.append(`order[${index}][column]`, name);
            search.append(`order[${index}][dir]`, order.dir);
        }
    });

    return search;
}

async function load(data: AjaxData, callback: AjaxCallback): Promise<void> {
    const empty: AjaxResponse = { draw: data.draw, recordsTotal: 0, recordsFiltered: 0, data: [] };

    try {
        const response = await fetch(`${props.url}?${query(data).toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        // Session over: the reload leads to the sign-in page.
        if (response.status === 401 || response.status === 419) {
            window.location.reload();
            return;
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        failed.value = false;
        callback((await response.json()) as AjaxResponse);
    } catch {
        failed.value = true;
        callback(empty);
    }
}

const options = computed<Config>(() => ({
    serverSide: true,
    processing: true,
    ajax: (data: AjaxData, callback: AjaxCallback) => void load(data, callback),
    searchDelay: 400,
    pageLength: 25,
    lengthMenu: [10, 25, 50, 100],
    autoWidth: false,
    language: {
        search: trans('common.datatable.search'),
        lengthMenu: trans('common.datatable.length_menu'),
        info: trans('common.datatable.info'),
        infoEmpty: trans('common.datatable.info_empty'),
        infoFiltered: trans('common.datatable.info_filtered'),
        emptyTable: trans('common.datatable.empty_table'),
        zeroRecords: trans('common.datatable.zero_records'),
        loadingRecords: trans('common.datatable.loading'),
        processing: trans('common.datatable.loading'),
        decimal: ',',
        // Narrow no-break space, as in « 1 234 ».
        thousands: String.fromCharCode(0x202f),
        // Buttons keep DataTables' symbols (« ‹ › »); screen readers get the words.
        aria: {
            orderable: trans('common.datatable.aria.orderable'),
            orderableReverse: trans('common.datatable.aria.orderable_reverse'),
            orderableRemove: trans('common.datatable.aria.orderable_remove'),
            paginate: {
                first: trans('common.datatable.paginate.first'),
                last: trans('common.datatable.paginate.last'),
                next: trans('common.datatable.paginate.next'),
                previous: trans('common.datatable.paginate.previous'),
                number: trans('common.datatable.paginate.number'),
            },
        },
    },
    ...props.options,
}));

/**
 * Ask the server for the rows again (after an action on a row): same page by
 * default, first page when the filters change.
 */
function reload(resetPaging = false): void {
    table.value?.dt?.ajax.reload(undefined, resetPaging);
}

watch(
    () => JSON.stringify(props.params ?? {}),
    () => reload(true),
);

defineExpose({ reload });
</script>

<template>
    <div :class="{ 'is-loading': loading }" :aria-busy="loading">
        <div v-if="failed" class="alert alert-danger" role="alert">
            {{ trans('common.datatable.error') }}
        </div>

        <DataTableVue
            ref="table"
            :columns="columns"
            :options="options"
            class="table table-hover align-middle w-100"
            @processing="onProcessing"
        >
            <template v-for="(_, name) in $slots" #[name]="slotProps">
                <slot :name="name" v-bind="slotProps ?? {}" />
            </template>
        </DataTableVue>
    </div>
</template>

<style scoped>
/* While the page loads, the rows are removed from view: the list shrinks to its
   header, with room left for "Chargement…" just under it. */
.is-loading :deep(tbody) {
    display: none;
}

.is-loading :deep(table) {
    margin-bottom: 4.5rem;
}

/* The counter and the page buttons still describe the previous page. */
.is-loading :deep(.dt-info),
.is-loading :deep(.dt-paging) {
    visibility: hidden;
}

:deep(.dt-processing) {
    top: 6rem;
    margin-top: 0;
}
</style>
