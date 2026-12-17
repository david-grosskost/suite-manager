<script setup lang="ts">
import { LteCard, LteInput, LteInputSwitch, LteSelect, LteTextarea } from '@adminlte/vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import FormTab from '@/Components/FormTab.vue';
import ServerReachability from '@/Components/ServerReachability.vue';
import serverRoutes from '@/routes/servers';
import {
    hostingFlags,
    type ProviderOption,
    type Server,
    type ServerFormFields,
} from '@/types/servers';

// "Informations générales" tab shared by the creation and edit forms of a
// server (inside FormLayout).
const props = defineProps<{
    providers: ProviderOption[];
    errors: Partial<Record<keyof ServerFormFields, string>>;
    /** The recorded server, in the edit form: whether it answers. */
    server?: Server;
}>();

const fields = defineModel<ServerFormFields>({ required: true });

// Checked at once, without waiting for the next scheduled check (up to 5 s).
// The fields being edited stay as they are.
const checking = ref(false);

function checkReachability(): void {
    if (!props.server) {
        return;
    }

    router.post(
        serverRoutes.reachability.url(props.server.id),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => (checking.value = true),
            onFinish: () => (checking.value = false),
        },
    );
}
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
                            autocomplete="off"
                            required
                        />
                    </div>
                    <div class="col-md-6">
                        <LteSelect
                            id="hosting_provider_id"
                            v-model="fields.hosting_provider_id"
                            :label="trans('servers.fields.provider')"
                            :options="providers"
                            :error="errors.hosting_provider_id"
                        />
                    </div>
                </div>

                <LteInput
                    id="host"
                    v-model="fields.host"
                    :label="trans('servers.fields.host')"
                    :error="errors.host"
                    :placeholder="trans('servers.form.host_placeholder')"
                    autocomplete="off"
                    fgroup-class="mb-0"
                    required
                />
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
            </LteCard>
        </div>

        <div class="col-12">
            <LteCard :title="trans('servers.form.ssh')" icon="bi-key">
                <template v-if="server?.can.check_reachability" #tools>
                    <button
                        type="button"
                        class="btn btn-outline-primary"
                        :disabled="checking"
                        @click="checkReachability"
                    >
                        <i class="bi bi-broadcast me-1" aria-hidden="true"></i>
                        {{ trans('servers.reachability.check') }}
                    </button>
                </template>

                <div v-if="server" class="mb-3">
                    <ServerReachability :server="server" />
                    <p class="form-text mb-0">{{ trans('servers.reachability.help') }}</p>
                </div>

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
                    {{ trans('servers.form.ssh_host_key_help_before') }}
                    <code class="user-select-all">{{
                        trans('servers.form.ssh_host_key_command', {
                            host:
                                fields.host.trim() ||
                                trans('servers.form.ssh_host_key_command_host'),
                        })
                    }}</code>
                    {{ trans('servers.form.ssh_host_key_help_after') }}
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
                    fgroup-class="mb-0"
                />
            </LteCard>
        </div>
    </FormTab>
</template>
