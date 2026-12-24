<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

import type { StandbyLink } from '@/types/hosting';

// What a person does on the two servers to link them: the commands of the
// server repository (docs/secours.md), filled in. Nothing is run from here, and
// the password of the copies is never shown.
defineProps<{ link: StandbyLink }>();

const shown = ref(false);
const copied = ref<string | null>(null);

async function copy(text: string): Promise<void> {
    await navigator.clipboard.writeText(text);
    copied.value = text;
    setTimeout(() => (copied.value = null), 2000);
}
</script>

<template>
    <LteCard
        :title="
            trans('hosting.setup.title', {
                server: link.server.name,
                standby: link.chosen?.name ?? '',
            })
        "
        icon="bi-list-check"
        class="mb-3"
    >
        <!-- Perhaps done already: folded, unlike what is known to be left to do. -->
        <div v-if="link.state === 'unknown'">
            <p>{{ trans('hosting.setup.unknown') }}</p>
            <button
                type="button"
                class="btn btn-outline-primary"
                :aria-expanded="shown"
                @click="shown = !shown"
            >
                {{ trans('hosting.setup.show') }}
            </button>
        </div>

        <ol v-if="shown || link.state !== 'unknown'" class="list-unstyled mb-0 mt-3">
            <li v-for="(step, index) in link.steps" :key="step.key" class="mb-4">
                <h3 class="h6">
                    {{ index + 1 }}. {{ trans(`hosting.setup.steps.${step.key}`) }}
                    <span class="badge text-bg-secondary ms-1">
                        {{ trans('hosting.setup.on', { server: step.server }) }}
                    </span>
                </h3>
                <p class="mb-2">
                    {{
                        trans(`hosting.setup.help.${step.key}`, {
                            server: link.server.name,
                            sender: link.sender ?? '',
                        })
                    }}
                </p>
                <template
                    v-for="block in [
                        { label: 'setting', text: step.setting },
                        ...step.commands.map((text) => ({ label: 'command', text })),
                    ]"
                    :key="block.text ?? block.label"
                >
                    <template v-if="block.text">
                        <p class="form-text mb-1">{{ trans(`hosting.setup.${block.label}`) }}</p>
                        <div class="d-flex align-items-start gap-2 mb-2">
                            <pre
                                class="flex-grow-1 bg-body-tertiary border rounded p-2 mb-0 small text-wrap text-break"
                            ><code>{{ block.text }}</code></pre>
                            <button
                                type="button"
                                class="btn btn-outline-primary btn-sm"
                                @click="copy(block.text)"
                            >
                                <i class="bi bi-clipboard me-1" aria-hidden="true"></i>
                                {{
                                    trans(
                                        copied === block.text
                                            ? 'hosting.setup.copied'
                                            : 'hosting.setup.copy',
                                    )
                                }}
                            </button>
                        </div>
                    </template>
                </template>
            </li>
        </ol>
        <p v-if="shown || link.state !== 'unknown'" class="mb-0 text-body-secondary">
            {{ trans('hosting.setup.check', { server: link.server.name }) }}
        </p>
    </LteCard>
</template>
