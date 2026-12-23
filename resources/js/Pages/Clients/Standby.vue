<script setup lang="ts">
import { LteCard, LteSelect } from '@adminlte/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ConfirmModal from '@/Components/ConfirmModal.vue';
import FormLayout from '@/Components/FormLayout.vue';
import FormTab from '@/Components/FormTab.vue';
import { home } from '@/routes';
import clientRoutes from '@/routes/clients';
import type { ClientFormClient, ClientStandbySettings } from '@/types/clients';

const props = defineProps<{
    client: ClientFormClient;
    settings: ClientStandbySettings;
    options: { value: string; label: string }[];
    loadError: string | null;
}>();

// A value the list does not hold: nothing is chosen in its place.
const form = useForm<{ setting: string }>({
    setting: props.settings.known ? props.settings.value : '',
});
const choices = computed(() =>
    props.settings.known
        ? props.options
        : [{ value: '', label: trans('clients.standby.choose') }, ...props.options],
);

const minutes = computed(() => (/^\d+$/.test(form.setting) ? form.setting : null));

// « Pas de copie »: its consequence is confirmed first, unless already chosen.
const confirmingOff = ref(false);

function submit(): void {
    if (form.setting === 'off' && props.settings.value !== 'off') {
        confirmingOff.value = true;
    } else {
        save();
    }
}

function save(): void {
    form.put(clientRoutes.standby.update.url(props.client.slug), {
        onFinish: () => (confirmingOff.value = false),
    });
}
</script>

<template>
    <div>
        <Head :title="trans('clients.standby.title')" />

        <FormLayout
            :title="trans('clients.standby.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('clients.index.title'), href: clientRoutes.index.url() },
                { label: client.name, href: clientRoutes.show.url(client.slug) },
                { label: trans('clients.standby.title') },
            ]"
            :submit-label="trans('clients.standby.submit')"
            submit-icon="bi-check-lg"
            :cancel-href="clientRoutes.show.url(client.slug)"
            :processing="form.processing || loadError !== null || !settings.environment_exists"
            @submit="submit"
        >
            <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
                <div class="col-lg-6">
                    <LteCard :title="trans('clients.standby.title')" icon="bi-life-preserver">
                        <p class="text-body-secondary">{{ trans('clients.standby.help') }}</p>
                        <p v-if="loadError" class="text-danger">{{ loadError }}</p>
                        <p v-else-if="!settings.environment_exists" class="text-danger">
                            {{ trans('clients.standby.no_environment') }}
                        </p>
                        <div v-if="!settings.known" class="alert alert-warning" role="status">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                            <code>{{ settings.value }}</code>.
                            {{ trans('clients.standby.unknown_value') }}
                        </div>
                        <LteSelect
                            id="setting"
                            v-model="form.setting"
                            :label="trans('clients.standby.field')"
                            :options="choices"
                            :error="form.errors.setting"
                            required
                        />
                        <p class="form-text">
                            {{ trans('clients.standby.frequency_help') }}
                            <template v-if="minutes">
                                {{
                                    trans('clients.standby.loss', {
                                        duration: trans(`clients.standby.durations.${minutes}`),
                                    })
                                }}
                            </template>
                            <template v-else-if="form.setting === 'default'">
                                {{ trans('clients.standby.default_help') }}
                            </template>
                        </p>
                        <p class="form-text mb-0">{{ trans('clients.standby.next_deploy') }}</p>
                    </LteCard>
                </div>
            </FormTab>
        </FormLayout>

        <ConfirmModal
            :open="confirmingOff"
            :title="trans('clients.standby.off_confirm_title')"
            :text="trans('clients.standby.off_confirm_text')"
            :processing="form.processing"
            @close="confirmingOff = false"
            @confirm="save"
        />
    </div>
</template>
