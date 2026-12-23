<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Deferred, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import { parisDateTime } from '@/monitoring';
import clientRoutes from '@/routes/clients';
import type { ClientStandby } from '@/types/clients';
import type { StandbyApplied } from '@/types/monitoring';

// « Réglage de la copie de secours »: what is chosen in GitHub, what the server
// does, and whether a deployment is missing between the two.
const props = defineProps<{
    slug: string;
    applied: StandbyApplied;
    // Read from GitHub after the page (items: [] when it could not be).
    standby?: { items: ClientStandby | []; error: string | null } | null;
    canEdit: boolean;
    /** « Déployer la version en prod » can be offered. */
    canRedeploy: boolean;
}>();

const emit = defineEmits<{ redeploy: [] }>();

const settings = computed<ClientStandby | null>(() =>
    props.standby && !Array.isArray(props.standby.items) ? props.standby.items : null,
);

const change = computed(() => settings.value?.change ?? 'none');
const changeTheme = {
    pending: { alert: 'info', icon: 'bi-hourglass-split' },
    checking: { alert: 'secondary', icon: 'bi-arrow-repeat' },
    blocked: { alert: 'warning', icon: 'bi-exclamation-triangle' },
    different: { alert: 'warning', icon: 'bi-exclamation-triangle' },
} as const;
</script>

<template>
    <LteCard :title="trans('clients.standby.title')" icon="bi-sliders" class="h-100">
        <dl class="row mb-2">
            <dt class="col-sm-5">{{ trans('clients.standby.chosen') }}</dt>
            <dd class="col-sm-7">
                <Deferred data="standby">
                    <template #fallback>
                        <span class="placeholder-glow d-block">
                            <span class="placeholder col-8"></span>
                        </span>
                    </template>
                    <span v-if="standby?.error" class="text-danger">{{ standby.error }}</span>
                    <template v-else-if="settings">
                        <template v-if="!settings.environment_exists">–</template>
                        <code v-else-if="!settings.known">{{ settings.label }}</code>
                        <template v-else>{{ settings.label }}</template>
                        <span v-if="settings.updated_at" class="d-block small text-body-secondary">
                            {{
                                trans('clients.standby.updated_at', {
                                    date: parisDateTime(settings.updated_at),
                                })
                            }}
                        </span>
                    </template>
                </Deferred>
            </dd>
            <dt class="col-sm-5">{{ trans('clients.standby.applied') }}</dt>
            <dd class="col-sm-7 mb-0">
                {{ applied.label }}
                <span v-if="applied.reason" class="d-block small text-body-secondary">
                    {{ applied.reason }}
                </span>
            </dd>
        </dl>

        <p v-if="settings && !settings.environment_exists" class="mb-2">
            {{ trans('clients.standby.no_environment') }}
        </p>
        <div v-if="settings && !settings.known" class="alert alert-warning py-2 mb-2" role="status">
            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
            {{ trans('clients.standby.unknown_value') }}
        </div>
        <div
            v-if="change !== 'none'"
            :class="`alert alert-${changeTheme[change].alert} py-2 mb-2`"
            role="status"
        >
            <i :class="`bi ${changeTheme[change].icon} me-1`" aria-hidden="true"></i>
            {{ trans(`clients.standby.changes.${change}`) }}
        </div>

        <div
            v-if="
                settings?.environment_exists && (canEdit || (canRedeploy && change === 'pending'))
            "
            class="d-flex flex-wrap gap-2"
        >
            <Link
                v-if="canEdit"
                :href="clientRoutes.standby.edit.url(slug)"
                class="btn btn-outline-primary"
            >
                <i class="bi bi-pencil me-1" aria-hidden="true"></i>
                {{ trans('clients.standby.edit') }}
            </Link>
            <button
                v-if="canRedeploy && change === 'pending'"
                type="button"
                class="btn btn-outline-secondary"
                @click="emit('redeploy')"
            >
                <i class="bi bi-rocket-takeoff me-1" aria-hidden="true"></i>
                {{ trans('clients.mail.deploy') }}
            </button>
        </div>
    </LteCard>
</template>
