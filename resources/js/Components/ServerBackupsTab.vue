<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import BackupLight from '@/Components/BackupLight.vue';
import FormTab from '@/Components/FormTab.vue';
import { bytes, parisDateTime } from '@/monitoring';
import clientRoutes from '@/routes/clients';
import type { ServerBackups } from '@/types/monitoring';

// The « Sauvegardes » tab of a server's page: shown only.
defineProps<{ backups: ServerBackups }>();
</script>

<template>
    <FormTab id="backups" :title="trans('monitoring.backups.title')" icon="bi-archive">
        <div v-if="!backups.known" class="col-12">
            <div class="alert alert-secondary mb-0" role="status">
                {{ trans('monitoring.backups.unknown_help') }}
            </div>
        </div>

        <div class="col-12">
            <LteCard :title="trans('monitoring.backups.last_run')" icon="bi-moon-stars">
                <dl class="row mb-0">
                    <dt class="col-sm-3">{{ trans('monitoring.backups.date') }}</dt>
                    <dd class="col-sm-9">
                        <template v-if="backups.last_run">
                            {{ parisDateTime(backups.last_run.at) }} ({{ backups.last_run.age }}),
                            {{ backups.last_run.type_label }}
                        </template>
                        <template v-else>–</template>
                    </dd>
                    <dt class="col-sm-3">{{ trans('monitoring.backups.result') }}</dt>
                    <dd class="col-sm-9">
                        <span
                            v-if="backups.last_run"
                            :class="`badge text-bg-${backups.last_run.succeeded ? 'success' : 'danger'}`"
                        >
                            <i
                                :class="`bi ${backups.last_run.succeeded ? 'bi-check-circle-fill' : 'bi-x-octagon-fill'} me-1`"
                                aria-hidden="true"
                            ></i>
                            {{
                                trans(
                                    backups.last_run.succeeded
                                        ? 'monitoring.backups.succeeded'
                                        : 'monitoring.backups.failed',
                                )
                            }}
                        </span>
                        <template v-else>–</template>
                    </dd>
                    <dt class="col-sm-3">{{ trans('monitoring.backups.size') }}</dt>
                    <dd class="col-sm-9">{{ bytes(backups.size_bytes) }}</dd>
                    <template v-for="copies in backups.standby_sizes" :key="copies.server">
                        <dt class="col-sm-3">
                            {{
                                trans('monitoring.backups.size_standby', { server: copies.server })
                            }}
                        </dt>
                        <dd class="col-sm-9">{{ bytes(copies.size_bytes) }}</dd>
                    </template>
                </dl>
                <p class="small text-body-secondary mb-0">
                    {{
                        backups.read_at
                            ? trans('monitoring.backups.read_at', {
                                  date: parisDateTime(backups.read_at),
                              })
                            : trans('monitoring.backups.never_read')
                    }}
                </p>
            </LteCard>
        </div>

        <div class="col-12">
            <LteCard
                :title="trans('monitoring.backups.productions')"
                icon="bi-briefcase"
                body-class="p-0"
            >
                <p v-if="backups.productions.length === 0" class="p-3 mb-0">
                    {{ trans('monitoring.backups.no_productions') }}
                </p>
                <div v-else class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('monitoring.backups.client') }}</th>
                                <th scope="col">{{ trans('monitoring.backups.nightly') }}</th>
                                <th scope="col">{{ trans('monitoring.backups.standby') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="production in backups.productions" :key="production.slug">
                                <td>
                                    <Link
                                        v-if="production.known && $page.props.auth.can.view_clients"
                                        :href="clientRoutes.show.url(production.slug)"
                                    >
                                        {{ production.name }}
                                    </Link>
                                    <template v-else>{{ production.name }}</template>
                                </td>
                                <td v-for="kind in ['nightly', 'standby'] as const" :key="kind">
                                    <BackupLight
                                        :state="production[kind].state"
                                        :label="production[kind].label"
                                    />
                                    <div v-if="production[kind].taken_at" class="small">
                                        {{ parisDateTime(production[kind].taken_at!) }} ({{
                                            production[kind].age
                                        }})
                                    </div>
                                    <div
                                        v-if="
                                            kind === 'standby' &&
                                            production.standby.taken_at &&
                                            production.standby.server
                                        "
                                        class="small text-body-secondary"
                                    >
                                        {{
                                            trans('monitoring.backups.kept_on', {
                                                server: production.standby.server,
                                            })
                                        }}
                                    </div>
                                    <div
                                        v-if="production[kind].detail"
                                        class="small text-body-secondary"
                                    >
                                        {{ production[kind].detail }}
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </LteCard>
        </div>
    </FormTab>
</template>
