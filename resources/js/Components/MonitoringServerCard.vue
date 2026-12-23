<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import MonitoringLight from '@/Components/MonitoringLight.vue';
import { percentage } from '@/monitoring';
import monitoringRoutes from '@/routes/monitoring';
import type { ServerLight } from '@/types/monitoring';

// The light of a server on its own page: the one of the monitoring page.
defineProps<{ light: ServerLight }>();
</script>

<template>
    <LteCard :title="trans('monitoring.card.title')" icon="bi-activity">
        <p class="mb-2"><MonitoringLight :state="light.state" :label="light.label" /></p>
        <dl class="row mb-2">
            <dt class="col-sm-5">{{ trans('monitoring.servers.cpu') }}</dt>
            <dd class="col-sm-7">{{ percentage(light.cpu) }}</dd>
            <dt class="col-sm-5">{{ trans('monitoring.servers.memory') }}</dt>
            <dd class="col-sm-7">{{ percentage(light.memory) }}</dd>
            <dt class="col-sm-5">{{ trans('monitoring.servers.disk') }}</dt>
            <dd class="col-sm-7 mb-0">{{ percentage(light.disk) }}</dd>
        </dl>
        <Link :href="monitoringRoutes.index.url()">{{ trans('monitoring.card.details') }}</Link>
    </LteCard>
</template>
