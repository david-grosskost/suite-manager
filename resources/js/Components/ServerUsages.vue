<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';

import { hostingFlags, type Server } from '@/types/servers';

// What a server hosts (demos, staging, production), as badges in a list.
defineProps<{
    server: Server;
}>();
</script>

<template>
    <div>
        <template v-for="flag in hostingFlags" :key="flag">
            <span v-if="server[flag]" class="badge rounded-pill text-bg-light border me-1">
                {{ trans(`servers.fields.${flag}`) }}
            </span>
        </template>
        <span v-if="!hostingFlags.some((flag) => server[flag])" class="text-body-secondary">
            {{ trans('servers.index.hosts_nothing') }}
        </span>
    </div>
</template>
