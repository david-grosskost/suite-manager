<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

// Every form of the suite-manager: one full-width card, the form-wide buttons
// at the top right of its header (as on the lists), sub-cards in its body.
// A sub-card may carry its own actions (LteCard's tools slot).
defineProps<{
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
        <LteCard theme="primary" variant="outline">
            <template #header>
                <div
                    class="d-flex flex-wrap gap-2 justify-content-between align-items-center w-100"
                >
                    <div class="text-body-secondary">
                        <slot name="intro" />
                    </div>
                    <div class="d-flex gap-2">
                        <Link :href="cancelHref" class="btn btn-outline-secondary">
                            {{ trans('common.form.cancel') }}
                        </Link>
                        <button type="submit" class="btn btn-primary" :disabled="processing">
                            <i
                                v-if="submitIcon"
                                :class="`bi ${submitIcon} me-1`"
                                aria-hidden="true"
                            ></i>
                            {{ submitLabel }}
                        </button>
                    </div>
                </div>
            </template>

            <div class="row g-3">
                <slot />
            </div>
        </LteCard>
    </form>
</template>
