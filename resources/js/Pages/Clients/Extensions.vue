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
import type { ClientEnvironment, ClientFormClient } from '@/types/clients';
import type { ExtensionOption } from '@/types/extensions';

const props = defineProps<{
    client: ClientFormClient;
    extensions: ExtensionOption[];
}>();

const form = useForm<{
    environment: ClientEnvironment;
    extensions: string[];
}>({
    environment: 'staging',
    extensions: [],
});

// The extensions ticked, by name, for the confirmation (those they need come with them).
const names = computed(() =>
    new Intl.ListFormat('fr', { type: 'conjunction' }).format(
        form.extensions.map(
            (slug) => props.extensions.find((extension) => extension.value === slug)?.label ?? slug,
        ),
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
