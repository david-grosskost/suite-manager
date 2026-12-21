<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import ExtensionPicker from '@/Components/ExtensionPicker.vue';
import demoRoutes from '@/routes/demos';
import type { Demo } from '@/types/demos';
import type { ExtensionOption } from '@/types/extensions';

// « Ajouter des extensions »: the catalogue, those the demo has shown ticked
// and locked (ExtensionPicker).
const props = defineProps<{ demo: Demo; extensions: ExtensionOption[] }>();
const open = defineModel<boolean>({ required: true });

const form = useForm<{ extensions: string[] }>({ extensions: [] });

function close(): void {
    if (!form.processing) {
        form.reset();
        form.clearErrors();
        open.value = false;
    }
}

function submit(): void {
    form.post(demoRoutes.extensions.store.url(props.demo.id), {
        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
}
</script>

<template>
    <LteModal
        :model-value="open"
        :title="trans('demos.extensions.title', { name: demo.client_name })"
        :static-backdrop="form.processing"
        size="lg"
        centered
        @update:model-value="close"
    >
        <form id="demo-extensions-form" @submit.prevent="submit">
            <p>{{ trans('demos.extensions.intro') }}</p>
            <p class="form-text mt-0">{{ trans('demos.extensions.required_help') }}</p>
            <ExtensionPicker
                v-model="form.extensions"
                :extensions="extensions"
                :installed="demo.extension_slugs"
                :errors="form.errors"
                id-prefix="add-extension"
            />
        </form>

        <template #footer>
            <button
                type="button"
                class="btn btn-secondary"
                :disabled="form.processing"
                @click="close"
            >
                {{ trans('common.form.cancel') }}
            </button>
            <button
                type="submit"
                form="demo-extensions-form"
                class="btn btn-primary"
                :disabled="form.processing || form.extensions.length === 0"
            >
                <span
                    v-if="form.processing"
                    class="spinner-border spinner-border-sm me-1"
                    aria-hidden="true"
                ></span>
                {{ trans('demos.extensions.submit') }}
            </button>
        </template>
    </LteModal>
</template>
