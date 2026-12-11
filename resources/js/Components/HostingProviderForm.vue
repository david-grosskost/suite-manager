<script setup lang="ts">
import { LteCard, LteInput } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';

import FormTab from '@/Components/FormTab.vue';

// "Informations générales" tab shared by the creation and edit forms of a
// hosting provider (inside FormLayout).
defineProps<{
    errors: Partial<Record<'name', string>>;
}>();

const name = defineModel<string>('name', { required: true });
</script>

<template>
    <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
        <div class="col-lg-6">
            <LteCard :title="trans('hosting_providers.form.identity')" icon="bi-building">
                <LteInput
                    id="name"
                    v-model="name"
                    :label="trans('hosting_providers.fields.name')"
                    :error="errors.name"
                    autocomplete="off"
                    aria-describedby="name-help"
                    fgroup-class="mb-1"
                    required
                />
                <p id="name-help" class="form-text mb-0">
                    {{ trans('hosting_providers.form.name_help') }}
                </p>
            </LteCard>
        </div>
    </FormTab>
</template>
