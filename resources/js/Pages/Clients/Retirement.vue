<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import ClientRetirementCard from '@/Components/ClientRetirementCard.vue';
import PageContent from '@/Components/PageContent.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientRetirement } from '@/types/clients';

// A client's retirement, followed every 10 seconds: once over, the server sends
// the page back to the list of clients, with its message.
defineProps<{ retirement: ClientRetirement }>();

usePoll(10000, { only: ['retirement'] }, { mode: 'rest' });
</script>

<template>
    <div>
        <Head :title="trans('clients.retire.page_title', { name: retirement.name })" />

        <PageContent
            :title="trans('clients.retire.page_title', { name: retirement.name })"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: retirement.name },
            ]"
        >
            <template #actions>
                <Link :href="clientRoutes.index.url()" class="btn btn-outline-secondary">
                    {{ trans('common.form.back') }}
                </Link>
            </template>

            <ClientRetirementCard :retirement="retirement" />
        </PageContent>
    </div>
</template>
