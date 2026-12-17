<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import EnvironmentChoice from '@/Components/EnvironmentChoice.vue';
import ExtensionPicker from '@/Components/ExtensionPicker.vue';
import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientEnvironment, ClientFormClient, KnownExtension } from '@/types/clients';

const props = defineProps<{
    client: ClientFormClient;
    knownExtensions: KnownExtension[];
}>();

const form = useForm<{
    environment: ClientEnvironment;
    extensions: string[];
    other_extensions: string;
}>({
    environment: 'staging',
    extensions: [],
    other_extensions: '',
});

const errors = computed<Partial<Record<string, string>>>(() => ({
    ...form.errors,
    extensions: Object.entries(form.errors).find(([key]) => key.startsWith('extensions'))?.[1],
}));

// The names as they will be sent, for the confirmation.
const names = computed(() =>
    [...form.extensions, ...form.other_extensions.split(/\s+/).filter((name) => name !== '')].join(
        ' ',
    ),
);

const confirming = ref(false);

function launch(): void {
    form.post(clientRoutes.extensions.store.url(props.client.slug), {
        onFinish: () => (confirming.value = false),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.actions.extensions.label')" />

        <FormLayout
            :title="trans('clients.actions.extensions.label')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.slug, href: clientRoutes.show.url(client.slug) },
                { label: trans('clients.actions.extensions.label') },
            ]"
            :submit-label="trans('clients.actions.submit')"
            submit-icon="bi-puzzle"
            :cancel-href="clientRoutes.show.url(client.slug)"
            :processing="form.processing"
            @submit="confirming = true"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.fields.environment')"
                        icon="bi-hdd-stack"
                        class="h-100"
                    >
                        <p class="text-body-secondary">
                            {{ trans('clients.actions.extensions.help') }}
                        </p>
                        <EnvironmentChoice
                            v-model="form.environment"
                            :error="form.errors.environment"
                        />
                    </LteCard>
                </div>
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.fields.extensions')"
                        icon="bi-puzzle"
                        class="h-100"
                    >
                        <ExtensionPicker
                            v-model:ticked="form.extensions"
                            v-model:other="form.other_extensions"
                            :known="knownExtensions"
                            :errors="errors"
                        />
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>

        <ConfirmModal
            :open="confirming"
            :title="
                trans('clients.actions.extensions.confirm_title', {
                    extensions: names,
                    environment: trans(`clients.environments.${form.environment}`),
                })
            "
            :text="trans('clients.actions.extensions.confirm_text')"
            :processing="form.processing"
            @close="confirming = false"
            @confirm="launch"
        />
    </div>
</template>
