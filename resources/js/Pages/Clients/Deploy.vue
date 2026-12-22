<script setup lang="ts">
import { LteCard, LteSelect } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import EnvironmentChoice from '@/Components/EnvironmentChoice.vue';
import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientEnvironment, ClientFormClient } from '@/types/clients';

const props = defineProps<{
    client: ClientFormClient;
    tags: string[];
    loadError: string | null;
}>();

const form = useForm<{ tag: string; environment: ClientEnvironment }>({
    tag: props.tags[0] ?? '',
    environment: 'staging',
});

const options = computed(() => props.tags.map((tag) => ({ value: tag, label: tag })));

// The form opens a confirmation first; the launch follows it.
const confirming = ref(false);

function launch(): void {
    form.post(clientRoutes.deploy.store.url(props.client.slug), {
        onFinish: () => (confirming.value = false),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.actions.deploy.label')" />

        <FormLayout
            :title="trans('clients.actions.deploy.label')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.name, href: clientRoutes.show.url(client.slug) },
                { label: trans('clients.actions.deploy.label') },
            ]"
            :submit-label="trans('clients.actions.submit')"
            submit-icon="bi-rocket-takeoff"
            :cancel-href="clientRoutes.show.url(client.slug)"
            :processing="form.processing || tags.length === 0"
            @submit="confirming = true"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard
                        :title="trans('clients.actions.deploy.label')"
                        icon="bi-rocket-takeoff"
                    >
                        <p class="text-body-secondary">
                            {{ trans('clients.actions.deploy.help') }}
                        </p>
                        <p v-if="loadError" class="text-danger">{{ loadError }}</p>
                        <p v-else-if="tags.length === 0">
                            {{ trans('clients.actions.deploy.none') }}
                        </p>
                        <LteSelect
                            v-else
                            id="tag"
                            v-model="form.tag"
                            :label="trans('clients.fields.version')"
                            :options="options"
                            :error="form.errors.tag"
                        />
                        <EnvironmentChoice
                            v-model="form.environment"
                            :error="form.errors.environment"
                        />
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>

        <ConfirmModal
            :open="confirming"
            :title="
                trans('clients.actions.deploy.confirm_title', {
                    tag: form.tag,
                    environment: trans(`clients.environments.${form.environment}`),
                })
            "
            :text="trans('clients.actions.deploy.confirm_text')"
            :processing="form.processing"
            @close="confirming = false"
            @confirm="launch"
        />
    </div>
</template>
