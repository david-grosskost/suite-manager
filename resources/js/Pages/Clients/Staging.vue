<script setup lang="ts">
import { LteCard, LteInputSwitch } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import ExtensionPicker from '@/Components/ExtensionPicker.vue';
import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientFormClient } from '@/types/clients';
import type { ExtensionOption } from '@/types/extensions';

const props = defineProps<{
    client: ClientFormClient;
    extensions: ExtensionOption[];
}>();

const form = useForm<{ refresh: boolean; extensions: string[] }>({
    refresh: true,
    extensions: [],
});

// Refused while another action runs on the staging (ClientActionRequest).
const busy = computed(() => (form.errors as Partial<Record<string, string>>).environment);

const confirming = ref(false);

function launch(): void {
    form.post(clientRoutes.staging.store.url(props.client.slug), {
        onFinish: () => (confirming.value = false),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.actions.staging.label')" />

        <FormLayout
            :title="trans('clients.actions.staging.label')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.name, href: clientRoutes.show.url(client.slug) },
                { label: trans('clients.actions.staging.label') },
            ]"
            :submit-label="trans('clients.actions.submit')"
            submit-icon="bi-cone-striped"
            :cancel-href="clientRoutes.show.url(client.slug)"
            :processing="form.processing"
            @submit="confirming = true"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.actions.staging.label')"
                        icon="bi-cone-striped"
                        class="h-100"
                    >
                        <p class="text-body-secondary">
                            {{ trans('clients.actions.staging.help') }}
                        </p>
                        <LteInputSwitch
                            id="refresh"
                            v-model="form.refresh"
                            :label="trans('clients.fields.refresh')"
                        />
                        <p class="form-text">{{ trans('clients.actions.staging.refresh_help') }}</p>
                        <div v-if="busy" class="text-danger small">
                            {{ busy }}
                        </div>
                    </LteCard>
                </div>
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.fields.extensions')"
                        icon="bi-puzzle"
                        class="h-100"
                    >
                        <ExtensionPicker
                            v-model="form.extensions"
                            :extensions="extensions"
                            :errors="form.errors"
                        />
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>

        <ConfirmModal
            :open="confirming"
            :title="trans('clients.actions.staging.confirm_title', { client: client.name })"
            :text="trans('clients.actions.staging.confirm_text')"
            :processing="form.processing"
            @close="confirming = false"
            @confirm="launch"
        />
    </div>
</template>
