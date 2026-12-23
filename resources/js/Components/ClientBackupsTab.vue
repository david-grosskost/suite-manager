<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import BackupLight from '@/Components/BackupLight.vue';
import { parisDateTime } from '@/monitoring';
import type { ClientBackups } from '@/types/monitoring';

// The « Sauvegardes » tab of a client: shown only, nothing is started nor
// restored from here.
const props = defineProps<{ backups: ClientBackups }>();

const cards = [
    { key: 'nightly', icon: 'bi-moon-stars', where: 'on_server' },
    { key: 'standby', icon: 'bi-life-preserver', where: 'kept_on' },
] as const;

const lists = computed(() => [
    { key: 'backup', dates: props.backups.backups },
    { key: 'standby', dates: props.backups.copies },
]);

const unknown = computed(
    () => props.backups.nightly.state === 'unknown' || props.backups.standby.state === 'unknown',
);
</script>

<template>
    <div v-if="!backups.in_production" class="col-12">
        <p class="mb-0">{{ trans('monitoring.backups.not_deployed') }}</p>
    </div>
    <div v-if="!backups.in_production" class="col-lg-6"><slot name="setting" /></div>
    <template v-if="backups.in_production">
        <div v-if="unknown" class="col-12">
            <div class="alert alert-secondary mb-0" role="status">
                {{ trans('monitoring.backups.unknown_help') }}
            </div>
        </div>

        <div v-for="card in cards" :key="card.key" class="col-lg-6">
            <LteCard
                :title="trans(`monitoring.backups.${card.key}`)"
                :icon="card.icon"
                class="h-100"
            >
                <p class="mb-2">
                    <BackupLight
                        :state="backups[card.key].state"
                        :label="backups[card.key].label"
                    />
                </p>
                <p v-if="backups[card.key].detail" class="mb-2">{{ backups[card.key].detail }}</p>
                <p class="mb-0">
                    {{ trans('monitoring.backups.latest') }} :
                    <template v-if="backups[card.key].taken_at">
                        <strong>{{ parisDateTime(backups[card.key].taken_at!) }}</strong>
                        ({{ backups[card.key].age }})
                    </template>
                    <template v-else>{{ trans('monitoring.backups.none') }}</template>
                </p>
                <p
                    v-if="backups[card.key].server && backups[card.key].taken_at"
                    class="mb-0 text-body-secondary"
                >
                    {{
                        trans(`monitoring.backups.${card.where}`, {
                            server: backups[card.key].server!,
                        })
                    }}
                </p>
            </LteCard>
        </div>

        <div class="col-12">
            <p class="mb-1">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                {{ trans('monitoring.backups.restore') }}
            </p>
            <p class="small text-body-secondary mb-0">
                {{
                    backups.read_at
                        ? trans('monitoring.backups.read_at', {
                              date: parisDateTime(backups.read_at),
                          })
                        : trans('monitoring.backups.never_read')
                }}
            </p>
        </div>

        <div class="col-12"><slot name="setting" /></div>

        <div v-for="list in lists" :key="list.key" class="col-lg-6">
            <LteCard
                :title="`${trans(`monitoring.backups.dates_${list.key}`)} (${list.dates.length})`"
                icon="bi-calendar3"
                class="h-100"
                body-class="p-0"
            >
                <p v-if="list.dates.length === 0" class="p-3 mb-0">
                    {{ trans('monitoring.backups.no_dates') }}
                </p>
                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('monitoring.backups.date') }}</th>
                                <th v-if="list.key === 'backup'" scope="col">
                                    {{ trans('monitoring.backups.type') }}
                                </th>
                                <th scope="col">
                                    {{
                                        trans(
                                            list.key === 'backup'
                                                ? 'monitoring.backups.server'
                                                : 'monitoring.backups.keeper',
                                        )
                                    }}
                                </th>
                                <th scope="col">{{ trans('monitoring.backups.snapshot') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="date in list.dates" :key="date.id">
                                <td class="text-nowrap">{{ parisDateTime(date.taken_at) }}</td>
                                <td v-if="list.key === 'backup'">{{ date.type_label }}</td>
                                <td>{{ date.kept_on ?? date.server }}</td>
                                <td>
                                    <code>{{ date.snapshot }}</code>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </LteCard>
        </div>
    </template>
</template>
