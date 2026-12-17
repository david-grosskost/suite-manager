<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Deferred, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormTab from '@/Components/FormTab.vue';
import type { ServerInstallations } from '@/types/servers';

// The « Installations » tab of a server's page: its demos, the clients'
// stagings and productions, read after the page (the productions come from
// GitHub). The count is in the tab's title once read.
defineProps<{
    installations?: ServerInstallations;
}>();

const blocks = [
    { key: 'demos', icon: 'bi-display' },
    { key: 'stagings', icon: 'bi-cone-striped' },
    { key: 'productions', icon: 'bi-briefcase' },
] as const;
</script>

<template>
    <FormTab
        id="installations"
        :title="
            installations
                ? trans('servers.installations.tab', { count: String(installations.count) })
                : trans('servers.installations.title')
        "
        icon="bi-box-seam"
    >
        <Deferred data="installations">
            <template #fallback>
                <div class="col-12 placeholder-glow" aria-hidden="true">
                    <span v-for="line in 3" :key="line" class="placeholder col-12 mb-2"></span>
                </div>
            </template>

            <div v-if="installations?.error" class="col-12">
                <div class="alert alert-warning mb-0" role="alert">
                    {{ installations.error }}
                </div>
            </div>

            <div v-for="block in blocks" :key="block.key" class="col-12">
                <LteCard
                    :title="`${trans(`servers.installations.${block.key}`)} (${installations?.[block.key].length ?? 0})`"
                    :icon="block.icon"
                >
                    <p v-if="!installations?.[block.key].length" class="text-body-secondary mb-0">
                        {{ trans('servers.installations.none') }}
                    </p>
                    <div v-else class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ trans('servers.installations.name') }}</th>
                                    <th>{{ trans('servers.installations.url') }}</th>
                                    <th>{{ trans('servers.installations.state') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in installations[block.key]"
                                    :key="row.href + row.url"
                                >
                                    <td>{{ row.name }}</td>
                                    <td>
                                        <a
                                            v-if="row.url"
                                            :href="row.url"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {{ row.url.replace('https://', '') }}
                                        </a>
                                    </td>
                                    <td>{{ row.state }}</td>
                                    <td class="text-end">
                                        <Link
                                            :href="row.href"
                                            class="btn btn-sm btn-outline-secondary"
                                        >
                                            {{ trans('servers.installations.open') }}
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </LteCard>
            </div>
        </Deferred>
    </FormTab>
</template>
