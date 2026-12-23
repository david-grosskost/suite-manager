<script setup lang="ts">
import { LteCard, LteInput, LteInputSwitch, LteModal, LteSelect, LteTextarea } from '@adminlte/vue';
import { router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import FormTab from '@/Components/FormTab.vue';
import MonitoringServerCard from '@/Components/MonitoringServerCard.vue';
import ServerReachability from '@/Components/ServerReachability.vue';
import serverRoutes from '@/routes/servers';
import type { ServerLight } from '@/types/monitoring';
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
    /** The other servers, one of which may take this one's productions over. */
    standbyServers: ProviderOption[];
    errors: Partial<Record<keyof ServerFormFields, string>>;
    /** The recorded server, in the edit form: whether it answers. */
    server?: Server;
    /** Its light, in the edit form (null without monitoring.view). */
    monitoring?: ServerLight | null;
}>();

const fields = defineModel<ServerFormFields>({ required: true });

// Checked at once, without waiting for the next scheduled check (up to 5 s),
// and without reloading the page: a modal waits for the answer, then the
// message shows as a toast and the « Statut » card takes the new dates. The
// fields being edited stay as they are.
interface ReachabilityCheck {
    answered: boolean;
    message: string;
    reachability: Server['reachability'];
}

const http = useHttp<Record<string, never>, ReachabilityCheck>();
const reachability = ref<Server['reachability'] | null>(null);
const shownServer = computed(() =>
    props.server
        ? { ...props.server, reachability: reachability.value ?? props.server.reachability }
        : null,
);

// Open for half a second at least: a modal closed while it opens stays on screen.
const checking = ref(false);
const MODAL_MINIMUM_MS = 500;

async function checkReachability(): Promise<void> {
    if (!props.server || checking.value) {
        return;
    }

    checking.value = true;
    const minimum = new Promise((resolve) => setTimeout(resolve, MODAL_MINIMUM_MS));

    try {
        const [result] = await Promise.all([
            http.post(serverRoutes.reachability.url(props.server.id)),
            minimum,
        ]);
        reachability.value = result.reachability;
        router.flash(() =>
            result.answered ? { success: result.message } : { error: result.message },
        );
    } catch {
        await minimum;
        router.flash(() => ({ error: trans('servers.reachability.check_failed') }));
    } finally {
        checking.value = false;
    }
}
</script>

<template>
    <FormTab id="general" :title="trans('servers.form.general')" icon="bi-info-circle">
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
                    required
                />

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

        <div class="col-lg-6 d-flex flex-column gap-3">
            <LteCard :title="trans('servers.form.hosts')" icon="bi-diagram-3">
                <LteInputSwitch
                    v-for="flag in hostingFlags"
                    :id="flag"
                    :key="flag"
                    v-model="fields[flag]"
                    :label="trans(`servers.fields.${flag}`)"
                />

                <!-- Native select: « Aucun » is null, which LteSelect does not take. -->
                <label for="standby_server_id" class="form-label mt-3">
                    {{ trans('servers.fields.standby_server') }}
                </label>
                <select
                    id="standby_server_id"
                    v-model="fields.standby_server_id"
                    class="form-select"
                    :class="{ 'is-invalid': errors.standby_server_id }"
                    aria-describedby="standby-server-help"
                >
                    <option :value="null">{{ trans('servers.form.standby_none') }}</option>
                    <option v-for="other in standbyServers" :key="other.value" :value="other.value">
                        {{ other.label }}
                    </option>
                </select>
                <div v-if="errors.standby_server_id" class="invalid-feedback">
                    {{ errors.standby_server_id }}
                </div>
                <p id="standby-server-help" class="form-text mb-0">
                    {{ trans('servers.form.standby_help') }}
                </p>
            </LteCard>

            <!-- Whether the recorded server answers: the edit form only. -->
            <LteCard v-if="server" :title="trans('servers.form.status')" icon="bi-broadcast">
                <template v-if="server.can.check_reachability" #tools>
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

                <ServerReachability v-if="shownServer" :server="shownServer" />
                <p class="form-text mb-0">{{ trans('servers.reachability.help') }}</p>
            </LteCard>

            <MonitoringServerCard v-if="monitoring" :light="monitoring" />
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

        <!-- While the server is checked: nothing to click, it closes by itself. -->
        <LteModal
            :model-value="checking"
            :title="trans('servers.reachability.checking')"
            static-backdrop
            centered
        >
            <template #header>
                <span class="spinner-border text-primary mx-auto" aria-hidden="true"></span>
            </template>
            <div class="text-center px-2 pb-3">
                <h2 class="h4 mb-2">{{ trans('servers.reachability.checking') }}</h2>
                <p class="mb-0 text-body-secondary">
                    {{ trans('servers.reachability.checking_text') }}
                </p>
            </div>
        </LteModal>
    </FormTab>
</template>
