<script setup lang="ts">
import { LteTabs } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import PageContent, { type Breadcrumb } from '@/Components/PageContent.vue';

// Every form page of the suite-manager: the form-wide buttons at the title's
// level, then bordered tabs (FormTab), each holding sub-cards. The first tab is
// "Informations générales". A sub-card may carry its own actions (LteCard's
// tools slot).
defineProps<{
    title: string;
    breadcrumbs: Breadcrumb[];
    submitLabel: string;
    submitIcon?: string;
    cancelHref: string;
    processing?: boolean;
}>();

const emit = defineEmits<{
    submit: [];
}>();
</script>

<template>
    <form novalidate @submit.prevent="emit('submit')">
        <PageContent :title="title" :breadcrumbs="breadcrumbs">
            <template #actions>
                <Link :href="cancelHref" class="btn btn-outline-secondary">
                    {{ trans('common.form.cancel') }}
                </Link>
                <button type="submit" class="btn btn-primary" :disabled="processing">
                    <i v-if="submitIcon" :class="`bi ${submitIcon} me-1`" aria-hidden="true"></i>
                    {{ submitLabel }}
                </button>
            </template>

            <p v-if="$slots.intro" class="text-body-secondary">
                <slot name="intro" />
            </p>

            <LteTabs class="form-tabs">
                <slot />
            </LteTabs>
        </PageContent>
    </form>
</template>

<style scoped>
/* The tab's content sits in a frame joined to the tab, so one sees what it holds. */
.form-tabs {
    --form-tabs-border: rgba(var(--bs-emphasis-color-rgb), 0.2);
}

.form-tabs :deep(.nav-tabs) {
    --bs-nav-tabs-border-color: var(--form-tabs-border);
    --bs-nav-tabs-link-active-border-color: var(--form-tabs-border) var(--form-tabs-border)
        var(--bs-body-bg);
}

.form-tabs :deep(.tab-content) {
    padding: 1rem;
    background-color: var(--bs-body-bg);
    border: var(--bs-border-width) solid var(--form-tabs-border);
    border-top: 0;
    border-radius: 0 0 var(--bs-border-radius) var(--bs-border-radius);
}
</style>
