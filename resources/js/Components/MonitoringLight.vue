<script setup lang="ts">
import type { MonitoringState } from '@/types/monitoring';

// The light of a server or a client. An icon and a text always go with the
// colour: never the colour alone.
defineProps<{ state: MonitoringState; label: string }>();

const looks: Record<MonitoringState, { theme: string; icon: string }> = {
    ok: { theme: 'success', icon: 'bi-check-circle-fill' },
    warning: { theme: 'warning', icon: 'bi-exclamation-triangle-fill' },
    problem: { theme: 'danger', icon: 'bi-x-octagon-fill' },
    unknown: { theme: 'secondary', icon: 'bi-question-circle-fill' },
};
</script>

<template>
    <span :class="`badge text-bg-${looks[state].theme}`">
        <i :class="`bi ${looks[state].icon} me-1`" aria-hidden="true"></i>{{ label }}
    </span>
</template>
