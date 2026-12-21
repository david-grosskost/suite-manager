<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import autoMergeRoutes from '@/routes/auto-merge';
import repositoryRoutes from '@/routes/repositories';
import salesAccountRoutes from '@/routes/sales-account';

// Projets › Configuration: one page whose tabs are its screens, each on its own
// address and shown only to the people allowed to open it. The active tab opens
// with a sentence saying what it is for.
const props = defineProps<{
    active: 'repositories' | 'auto_merge' | 'sales_account';
}>();

const page = usePage();

const tabs = computed(() => {
    const can = page.props.auth.can;

    return [
        {
            key: 'repositories',
            href: repositoryRoutes.index.url(),
            icon: 'bi-github',
            visible: can.manage_repositories,
        },
        {
            key: 'auto_merge',
            href: autoMergeRoutes.index.url(),
            icon: 'bi-sign-merge-right',
            visible: can.manage_repositories,
        },
        {
            key: 'sales_account',
            href: salesAccountRoutes.edit.url(),
            icon: 'bi-person-badge',
            visible: can.manage_sales_account,
        },
    ].filter((tab) => tab.visible);
});
</script>

<template>
    <div class="framed-tabs">
        <ul class="nav nav-tabs" role="tablist">
            <li v-for="tab in tabs" :key="tab.key" class="nav-item">
                <Link
                    :href="tab.href"
                    class="nav-link"
                    :class="{ active: tab.key === props.active }"
                    :aria-current="tab.key === props.active ? 'page' : undefined"
                >
                    <i :class="`bi ${tab.icon} me-1`" aria-hidden="true"></i>
                    {{ trans(`common.configuration.${tab.key}`) }}
                </Link>
            </li>
        </ul>
        <div class="tab-content">
            <p class="lead fs-6 fw-semibold">
                {{ trans(`common.configuration.${props.active}_purpose`) }}
            </p>
            <slot />
        </div>
    </div>
</template>
