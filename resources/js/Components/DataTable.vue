<script setup lang="ts">
import 'datatables.net-bs5/css/dataTables.bootstrap5.css';

import type { ColumnOptions, Config } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import DataTableVue from 'datatables.net-vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

// Every list of the suite-manager: DataTables (sorting, search, pages in the
// browser) with Bootstrap 5 styling and the French texts of lang/fr.
// Cells holding typed-in text must use DataTablesCore.render.text() (escaped);
// badges and buttons go in slots named after the column: render: { display: '#actions' }.
DataTableVue.use(DataTablesCore);

const props = defineProps<{
    data: object[];
    columns: ColumnOptions[];
    options?: Config;
}>();

const options = computed<Config>(() => ({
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
</script>

<template>
    <DataTableVue
        :data="data"
        :columns="columns"
        :options="options"
        class="table table-hover align-middle w-100"
    >
        <template v-for="(_, name) in $slots" #[name]="slotProps">
            <slot :name="name" v-bind="slotProps ?? {}" />
        </template>
    </DataTableVue>
</template>
