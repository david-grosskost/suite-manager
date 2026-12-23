<script setup lang="ts">
import type { BackupState } from '@/types/monitoring';

// The light of a backup or of a standby copy. An icon and a text always go
// with the colour: never the colour alone.
defineProps<{ state: BackupState; label: string }>();

const looks: Record<BackupState, { theme: string; icon: string }> = {
    ok: { theme: 'success', icon: 'bi-check-circle-fill' },
    pending: { theme: 'info', icon: 'bi-hourglass-split' },
    late: { theme: 'warning', icon: 'bi-clock-fill' },
    missing: { theme: 'danger', icon: 'bi-x-octagon-fill' },
    unknown: { theme: 'secondary', icon: 'bi-question-circle-fill' },
    disabled: { theme: 'secondary', icon: 'bi-dash-circle' },
};
</script>

<template>
    <span :class="`badge text-bg-${looks[state].theme}`">
        <i :class="`bi ${looks[state].icon} me-1`" aria-hidden="true"></i>{{ label }}
    </span>
</template>
