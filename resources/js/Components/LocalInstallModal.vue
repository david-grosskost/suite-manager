<script setup lang="ts">
import { LteModal } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import type { LocalInstall } from '@/types/clients';

// « Installer en local »: the prerequisites, the command to paste in Git Bash
// (App\Support\LocalInstall) and a reminder. The suite-manager runs nothing on
// the computer: the copy is a GitHub workflow, recorded there.
const props = defineProps<{
    kind: 'client' | 'demo';
    name: string;
    // Null: the command could not be prepared.
    install: LocalInstall | null;
}>();
const open = defineModel<boolean>({ required: true });

const requirements = ['docker', 'git', 'make', 'proxy', 'gh', 'access'] as const;

const copied = ref(false);

async function copy(): Promise<void> {
    if (props.install) {
        await navigator.clipboard.writeText(props.install.command);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    }
}
</script>

<template>
    <LteModal
        v-model="open"
        :title="trans(`local_install.title_${kind}`, { name })"
        size="lg"
        centered
    >
        <p>{{ trans(`local_install.intro_${kind}`) }}</p>

        <h3 class="h6">{{ trans('local_install.prerequisites') }}</h3>
        <ul class="list-unstyled mb-3">
            <li v-for="requirement in requirements" :key="requirement" class="d-flex gap-2 mb-2">
                <i class="bi bi-check2-square text-body-secondary" aria-hidden="true"></i>
                <div>
                    <strong>{{
                        trans(`local_install.requirements.${requirement}.label`, {
                            repository: install?.repository ?? '',
                        })
                    }}</strong>
                    <span class="d-block form-text mt-0">
                        {{ trans(`local_install.requirements.${requirement}.help`) }}
                    </span>
                </div>
            </li>
        </ul>

        <template v-if="install">
            <h3 class="h6">{{ trans('local_install.command') }}</h3>
            <p class="form-text mt-0">
                {{
                    trans('local_install.command_help', {
                        dir: install.directory.replace(/\/[^/]+$/, ''),
                    })
                }}
                <template v-if="kind === 'client'">
                    {{
                        install.version
                            ? trans('local_install.version', { version: install.version })
                            : trans('local_install.version_unknown')
                    }}
                </template>
            </p>
            <div class="d-flex align-items-start gap-2 mb-3">
                <pre
                    class="flex-grow-1 bg-body-tertiary border rounded p-2 mb-0 small text-wrap text-break"
                ><code>{{ install.command }}</code></pre>
                <button type="button" class="btn btn-outline-primary" @click="copy">
                    <i class="bi bi-clipboard me-1" aria-hidden="true"></i>
                    {{ trans(copied ? 'local_install.copied' : 'local_install.copy') }}
                </button>
            </div>

            <div class="alert alert-warning mb-0">
                <strong>{{ trans('local_install.reminder') }}</strong>
                <p class="mb-1">
                    {{ trans(`local_install.reminder_${kind}`, { command: install.uninstall }) }}
                </p>
                <p class="mb-0">{{ trans('local_install.traced') }}</p>
            </div>
        </template>
        <div v-else class="alert alert-danger mb-0">{{ trans('local_install.unavailable') }}</div>

        <template #footer>
            <button type="button" class="btn btn-secondary" @click="open = false">
                {{ trans('local_install.close') }}
            </button>
        </template>
    </LteModal>
</template>
