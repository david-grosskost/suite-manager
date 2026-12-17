<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import type { Server } from '@/types/servers';

// Whether the server answered on its SSH port at the last check, since when,
// and when that check ran.
const props = defineProps<{
    server: Server;
}>();

const state = computed(() => {
    switch (props.server.reachability.reachable) {
        case true:
            return { theme: 'success', label: 'servers.reachability.reachable' };
        case false:
            return { theme: 'danger', label: 'servers.reachability.unreachable' };
        default:
            return { theme: 'secondary', label: 'servers.reachability.unknown' };
    }
});

function format(date: string): string {
    return new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
}
</script>

<template>
    <div>
        <span :class="`badge text-bg-${state.theme}`">{{ trans(state.label) }}</span>
        <span
            v-if="server.reachability.reachable !== null && server.reachability.changed_at"
            :class="`small ms-1 ${server.reachability.reachable ? 'text-body-secondary' : 'text-danger'}`"
        >
            {{
                trans('servers.reachability.since', {
                    date: format(server.reachability.changed_at),
                })
            }}
        </span>
        <div v-if="server.reachability.checked_at" class="text-body-secondary small">
            {{
                trans('servers.reachability.checked_at', {
                    date: format(server.reachability.checked_at),
                })
            }}
        </div>
    </div>
</template>
