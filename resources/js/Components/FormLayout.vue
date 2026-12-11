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

            <LteTabs class="framed-tabs">
                <slot />
            </LteTabs>
        </PageContent>
    </form>
</template>
