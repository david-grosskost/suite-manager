<script setup lang="ts">
import { LteTabs } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import PageContent, { type Breadcrumb } from '@/Components/PageContent.vue';

// Every form page of the suite-manager: the form-wide buttons at the title's
// level, then bordered tabs (FormTab), each holding sub-cards. The first tab is
// "Informations générales". A sub-card may carry its own actions (LteCard's
// tools slot).
const props = defineProps<{
    title: string;
    breadcrumbs: Breadcrumb[];
    submitLabel: string;
    submitIcon?: string;
    cancelHref: string;
    processing?: boolean;
    /** The open tab has nothing to save (a list): no submit button. */
    readOnly?: boolean;
}>();

// The open tab (id of its FormTab), for the pages that need to know it.
const tab = defineModel<string>('tab');

const emit = defineEmits<{
    submit: [];
}>();

// Enter in the search box of a list must not save the form either.
function onSubmit(): void {
    if (!props.readOnly) {
        emit('submit');
    }
}
</script>

<template>
    <form novalidate @submit.prevent="onSubmit">
        <PageContent :title="title" :breadcrumbs="breadcrumbs">
            <template #actions>
                <Link :href="cancelHref" class="btn btn-outline-secondary">
                    {{ trans(readOnly ? 'common.form.back' : 'common.form.cancel') }}
                </Link>
                <button
                    v-if="!readOnly"
                    type="submit"
                    class="btn btn-primary"
                    :disabled="processing"
                >
                    <i v-if="submitIcon" :class="`bi ${submitIcon} me-1`" aria-hidden="true"></i>
                    {{ submitLabel }}
                </button>
            </template>

            <p v-if="$slots.intro" class="text-body-secondary">
                <slot name="intro" />
            </p>

            <!-- What the person must know before sending the form, in a warning block. -->
            <div v-if="$slots.notice" class="alert alert-warning d-flex align-items-start gap-2">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div><slot name="notice" /></div>
            </div>

            <LteTabs v-model="tab" class="framed-tabs">
                <slot />
            </LteTabs>
        </PageContent>
    </form>
</template>
