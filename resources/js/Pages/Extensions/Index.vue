<script setup lang="ts">
import type { ColumnOptions } from 'datatables.net-bs5';
import DataTablesCore from 'datatables.net-bs5';
import { LteCard } from '@adminlte/vue';
import { Head, router, useHttp, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, ref, useTemplateRef, watch } from 'vue';

import DataTable from '@/Components/DataTable.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import extensionRoutes from '@/routes/extensions';
import type { Extension, ExtensionSync } from '@/types/extensions';

const props = defineProps<{
    lastSync: ExtensionSync | null;
}>();

const table = useTemplateRef<InstanceType<typeof DataTable>>('table');

// `name`: the column's name for sorting on the server (ExtensionListRequest).
const columns: ColumnOptions[] = [
    {
        title: trans('extensions.fields.name'),
        name: 'name',
        data: 'name',
        render: { display: '#name' },
    },
    {
        title: trans('extensions.fields.description'),
        data: 'description',
        orderable: false,
        render: DataTablesCore.render.text(),
    },
    {
        title: trans('extensions.fields.latest_version'),
        name: 'latest_version',
        data: 'latest_version',
        className: 'text-nowrap',
        render: { display: '#version' },
    },
    {
        title: trans('extensions.fields.requires'),
        data: 'requires',
        orderable: false,
        render: { display: '#requires' },
    },
    {
        title: trans('extensions.fields.is_default'),
        name: 'is_default',
        data: 'is_default',
        className: 'text-center',
        render: { display: '#is_default' },
    },
    {
        title: trans('extensions.fields.active'),
        name: 'active',
        data: 'active',
        className: 'text-center',
        render: { display: '#active' },
    },
    {
        title: trans('extensions.fields.links'),
        data: null,
        orderable: false,
        className: 'text-end text-nowrap',
        render: { display: '#links' },
    },
];

// « Par défaut » and « active » are saved at once, without a visit (useHttp)
// nor reading the rows again: the row keeps the saved values here, and the
// message shows as a toast. While one is saved, the others wait (disabled).
type Setting = 'is_default' | 'active';

interface SavedSetting {
    message: string;
    extension: Extension;
}

const saved = reactive<Record<number, Pick<Extension, Setting>>>({});
const http = useHttp<Partial<Record<Setting, boolean>>, SavedSetting>({});

function value(extension: Extension, setting: Setting): boolean {
    return saved[extension.id]?.[setting] ?? extension[setting];
}

async function save(extension: Extension, setting: Setting, event: Event): Promise<void> {
    const checkbox = event.target as HTMLInputElement;
    const wanted = checkbox.checked;

    try {
        const result = await http
            .transform(() => ({ [setting]: wanted }))
            .patch(extensionRoutes.update.url(extension.id));
        saved[extension.id] = {
            is_default: result.extension.is_default,
            active: result.extension.active,
        };
        router.flash(() => ({ success: result.message }));
    } catch {
        checkbox.checked = !wanted;
        router.flash(() => ({
            error: trans('extensions.index.save_failed', { name: extension.name }),
        }));
    }
}

const running = computed(() => props.lastSync?.running === true);

// Follows a synchronisation until its end, then reads the rows again.
const { start, stop } = usePoll(3000, { only: ['lastSync'] }, { autoStart: running.value });
watch(running, (isRunning, wasRunning) => {
    if (isRunning) {
        start();
    } else {
        stop();
        if (wasRunning) {
            // The rows read again carry the saved settings.
            Object.keys(saved).forEach((id) => delete saved[Number(id)]);
            table.value?.reload();
        }
    }
});

const sending = ref(false);

function synchronise(): void {
    router.post(
        extensionRoutes.sync.url(),
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}

function dateTime(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}

function day(date: string): string {
    return new Date(date).toLocaleDateString('fr-FR', { dateStyle: 'short' });
}
</script>

<template>
    <div>
        <Head :title="trans('extensions.index.title')" />

        <PageContent
            :title="trans('extensions.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('extensions.index.title') },
            ]"
        >
            <template #actions>
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="running || sending"
                    @click="synchronise"
                >
                    <span
                        v-if="running || sending"
                        class="spinner-border spinner-border-sm me-1"
                        aria-hidden="true"
                    ></span>
                    <i v-else class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>
                    {{ trans('extensions.index.sync') }}
                </button>
            </template>

            <p class="mb-1">{{ trans('extensions.index.purpose') }}</p>
            <p class="text-body-secondary small mb-3">
                <template v-if="lastSync === null">{{
                    trans('extensions.index.never_synced')
                }}</template>
                <template v-else-if="running">{{ trans('extensions.index.running') }}</template>
                <span v-else-if="lastSync.status === 'failed'" class="text-danger">
                    {{
                        trans('extensions.index.failed', {
                            date: dateTime(lastSync.at),
                            error: lastSync.error ?? '',
                        })
                    }}
                </span>
                <template v-else>
                    {{ trans('extensions.index.last_sync', { date: dateTime(lastSync.at) }) }}
                </template>
            </p>

            <LteCard>
                <DataTable
                    ref="table"
                    :url="extensionRoutes.data.url()"
                    :columns="columns"
                    :options="{ order: [[0, 'asc']] }"
                >
                    <template #name="{ rowData }: { rowData: Extension }">
                        <span class="fw-semibold">{{ rowData.name }}</span>
                        <code class="d-block small">{{ rowData.slug }}</code>
                        <span
                            v-if="rowData.provided_by_core"
                            class="badge text-bg-info"
                            :title="trans('extensions.index.core_help')"
                        >
                            {{ trans('extensions.index.core') }}
                        </span>
                        <span v-if="rowData.missing" class="badge text-bg-warning">
                            {{ trans('extensions.index.missing') }}
                        </span>
                    </template>

                    <template #version="{ rowData }: { rowData: Extension }">
                        <template v-if="rowData.latest_version">
                            {{ rowData.latest_version }}
                            <span
                                v-if="rowData.released_at"
                                class="d-block small text-body-secondary"
                            >
                                {{ day(rowData.released_at) }}
                            </span>
                        </template>
                        <span v-else class="text-body-secondary">
                            {{ trans('extensions.index.no_release') }}
                        </span>
                    </template>

                    <template #requires="{ rowData }: { rowData: Extension }">
                        <code v-for="slug in rowData.requires" :key="slug" class="d-block small">
                            {{ slug }}
                        </code>
                    </template>

                    <template #is_default="{ rowData }: { rowData: Extension }">
                        <input
                            type="checkbox"
                            class="form-check-input"
                            :checked="value(rowData, 'is_default')"
                            :disabled="rowData.provided_by_core || http.processing"
                            :title="
                                rowData.provided_by_core
                                    ? trans('extensions.index.core_help')
                                    : undefined
                            "
                            :aria-label="`${trans('extensions.fields.is_default')} : ${rowData.name}`"
                            @change="save(rowData, 'is_default', $event)"
                        />
                    </template>

                    <template #active="{ rowData }: { rowData: Extension }">
                        <div class="form-check form-switch d-inline-block mb-0">
                            <input
                                type="checkbox"
                                role="switch"
                                class="form-check-input"
                                :checked="value(rowData, 'active')"
                                :disabled="http.processing"
                                :aria-label="`${trans('extensions.fields.active')} : ${rowData.name}`"
                                @change="save(rowData, 'active', $event)"
                            />
                        </div>
                    </template>

                    <template #links="{ rowData }: { rowData: Extension }">
                        <a
                            v-if="rowData.repository_url"
                            :href="rowData.repository_url"
                            class="btn btn-sm btn-outline-secondary"
                            target="_blank"
                            rel="noopener"
                            :title="trans('extensions.index.repository')"
                        >
                            <i class="bi bi-github" aria-hidden="true"></i>
                            <span class="visually-hidden">{{
                                trans('extensions.index.repository')
                            }}</span>
                        </a>
                    </template>
                </DataTable>
            </LteCard>
        </PageContent>
    </div>
</template>
