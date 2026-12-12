<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';

// The client's logo, optional: choosing a file (or dropping it on the field)
// shows it before it is sent. The server checks its format and size.
defineProps<{
    id: string;
    label: string;
    help: string;
    error?: string;
}>();

const file = defineModel<File | null>({ required: true });

const input = useTemplateRef<HTMLInputElement>('input');
const preview = ref<string | null>(null);

function releasePreview(): void {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
        preview.value = null;
    }
}

function onChange(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function remove(): void {
    file.value = null;
    if (input.value) {
        input.value.value = '';
    }
}

watch(file, (chosen) => {
    releasePreview();
    if (chosen?.type.startsWith('image/')) {
        preview.value = URL.createObjectURL(chosen);
    }
});

onBeforeUnmount(releasePreview);
</script>

<template>
    <div>
        <label :for="id" class="form-label">{{ label }}</label>
        <div class="d-flex gap-2">
            <input
                :id="id"
                ref="input"
                type="file"
                accept="image/png,image/jpeg,image/gif"
                class="form-control"
                :class="{ 'is-invalid': error }"
                :aria-describedby="`${id}-help`"
                @change="onChange"
            />
            <button
                v-if="file"
                type="button"
                class="btn btn-outline-secondary"
                :aria-label="trans('demos.create.logo_remove')"
                @click="remove"
            >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
        <p :id="`${id}-help`" class="form-text mb-0">{{ help }}</p>
        <img
            v-if="preview"
            :src="preview"
            :alt="trans('demos.create.logo_preview')"
            class="logo-preview img-thumbnail mt-2"
        />
    </div>
</template>

<style scoped>
.logo-preview {
    max-width: 12rem;
    max-height: 5rem;
}
</style>
