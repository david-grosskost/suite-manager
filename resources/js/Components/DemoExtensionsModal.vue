<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import demoRoutes from '@/routes/demos';
import type { Demo, DemoExtensionOption } from '@/types/demos';

// « Ajouter des extensions »: those the demo does not have yet. An extension
// needed by a ticked one is ticked and locked, as in the creation form.
const props = defineProps<{ demo: Demo; extensions: DemoExtensionOption[] }>();
const open = defineModel<boolean>({ required: true });

const form = useForm<{ extensions: string[] }>({ extensions: [] });

function isRequired(extension: DemoExtensionOption): boolean {
    return props.extensions.some(
        (other) =>
            other.requires.includes(extension.value) && form.extensions.includes(other.value),
    );
}

function toggle(extension: DemoExtensionOption): void {
    form.extensions = form.extensions.includes(extension.value)
        ? form.extensions.filter((value) => value !== extension.value)
        : [...form.extensions, extension.value];
}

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
            <template v-if="extensions.length">
                <p class="form-text mt-0">{{ trans('demos.extensions.required_help') }}</p>
                <div v-for="extension in extensions" :key="extension.value" class="form-check mb-2">
                    <input
                        :id="`add-extension-${extension.value}`"
                        type="checkbox"
                        class="form-check-input"
                        :checked="
                            form.extensions.includes(extension.value) || isRequired(extension)
                        "
                        :disabled="isRequired(extension)"
                        @change="toggle(extension)"
                    />
                    <label :for="`add-extension-${extension.value}`" class="form-check-label w-100">
                        {{ extension.label }}
                        <span class="d-block form-text mt-0">{{ extension.description }}</span>
                    </label>
                </div>
            </template>
            <p v-else class="text-body-secondary mb-0">{{ trans('demos.extensions.none_left') }}</p>
            <div
                v-for="(message, field) in form.errors"
                :key="field"
                class="invalid-feedback d-block"
            >
                {{ message }}
            </div>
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
