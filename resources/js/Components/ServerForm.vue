<script setup lang="ts">
import { LteCard, LteInput, LteInputSwitch, LteSelect, LteTextarea } from '@adminlte/vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import FormTab from '@/Components/FormTab.vue';
import hostingProviderRoutes from '@/routes/hosting-providers';
import { hostingFlags, type ProviderOption, type ServerFormFields } from '@/types/servers';

// "Informations générales" tab shared by the creation and edit forms of a
// server (inside FormLayout).
defineProps<{
    providers: ProviderOption[];
    errors: Partial<Record<keyof ServerFormFields, string>>;
}>();

const fields = defineModel<ServerFormFields>({ required: true });
</script>

<template>
    <FormTab id="general" :title="trans('common.form.general_tab')" icon="bi-info-circle">
        <div class="col-lg-6">
            <LteCard :title="trans('servers.form.identity')" icon="bi-hdd-stack" class="h-100">
                <div class="row">
                    <div class="col-md-6">
                        <LteInput
                            id="name"
                            v-model="fields.name"
                            :label="trans('servers.fields.name')"
                            :error="errors.name"
                            placeholder="vps-…"
                            autocomplete="off"
                            aria-describedby="name-help"
                            fgroup-class="mb-1"
                            required
                        />
                        <p id="name-help" class="form-text mt-0">
                            {{ trans('servers.form.name_help') }}
                        </p>
                    </div>
                    <div class="col-md-6">
                        <LteSelect
                            id="hosting_provider_id"
                            v-model="fields.hosting_provider_id"
                            :label="trans('servers.fields.provider')"
                            :options="providers"
                            :error="errors.hosting_provider_id"
                            aria-describedby="provider-help"
                            fgroup-class="mb-1"
                        />
                        <p id="provider-help" class="form-text mt-0">
                            {{ trans('servers.form.provider_help') }}
                            <Link :href="hostingProviderRoutes.index.url()">
                                {{ trans('common.menu.hosting_providers') }}
                            </Link>
                        </p>
                    </div>
                </div>

                <LteInput
                    id="host"
                    v-model="fields.host"
                    :label="trans('servers.fields.host')"
                    :error="errors.host"
                    placeholder="vps-….david-grosskost.fr"
                    autocomplete="off"
                    aria-describedby="host-help"
                    fgroup-class="mb-1"
                    required
                />
                <p id="host-help" class="form-text mb-0">
                    {{ trans('servers.form.host_help') }}
                </p>
            </LteCard>
        </div>

        <div class="col-lg-6">
            <LteCard :title="trans('servers.form.hosts')" icon="bi-diagram-3" class="h-100">
                <LteInputSwitch
                    v-for="flag in hostingFlags"
                    :id="flag"
                    :key="flag"
                    v-model="fields[flag]"
                    :label="trans(`servers.fields.${flag}`)"
                />
                <p class="form-text mb-0">{{ trans('servers.form.hosts_help') }}</p>
            </LteCard>
        </div>

        <div class="col-12">
            <LteCard :title="trans('servers.form.ssh')" icon="bi-key">
                <LteTextarea
                    id="ssh_host_key"
                    v-model="fields.ssh_host_key"
                    :label="trans('servers.fields.ssh_host_key')"
                    :error="errors.ssh_host_key"
                    :rows="3"
                    placeholder="ssh-ed25519 AAAA…"
                    aria-describedby="ssh-host-key-help"
                    class="font-monospace"
                    fgroup-class="mb-1"
                />
                <p id="ssh-host-key-help" class="form-text mb-0">
                    {{ trans('servers.form.ssh_host_key_help') }}
                </p>
            </LteCard>
        </div>

        <div class="col-12">
            <LteCard :title="trans('servers.fields.comment')" icon="bi-chat-left-text">
                <LteTextarea
                    id="comment"
                    v-model="fields.comment"
                    :label="trans('servers.fields.comment')"
                    :error="errors.comment"
                    :rows="4"
                    aria-describedby="comment-help"
                    fgroup-class="mb-1"
                />
                <p id="comment-help" class="form-text mb-0">
                    {{ trans('servers.form.comment_help') }}
                </p>
            </LteCard>
        </div>
    </FormTab>
</template>
