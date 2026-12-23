<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import MonitoringLight from '@/Components/MonitoringLight.vue';
import { certificate, milliseconds } from '@/monitoring';
import monitoringRoutes from '@/routes/monitoring';
import type { SiteLight } from '@/types/monitoring';

// The light of a client's production on its own page: the one of the
// monitoring page.
defineProps<{ light: SiteLight }>();
</script>

<template>
    <LteCard :title="trans('monitoring.card.title')" icon="bi-activity" class="h-100">
        <p class="mb-2"><MonitoringLight :state="light.state" :label="light.label" /></p>
        <dl class="row mb-2">
            <dt class="col-sm-5">{{ trans('monitoring.sites.duration') }}</dt>
            <dd class="col-sm-7">{{ milliseconds(light.duration_ms) }}</dd>
            <dt class="col-sm-5">{{ trans('monitoring.sites.certificate') }}</dt>
            <dd class="col-sm-7 mb-0">{{ certificate(light.certificate_days) }}</dd>
        </dl>
        <Link :href="monitoringRoutes.index.url()">{{ trans('monitoring.card.details') }}</Link>
    </LteCard>
</template>
