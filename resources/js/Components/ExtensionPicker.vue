<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

import type { ExtensionOption } from '@/types/extensions';

// The one way to choose extensions: a new demo, « Ajouter des extensions » to a
// demo, a client's staging and « Installer des extensions ». The server sends
// only the extensions a person may choose (ExtensionOptionResource::offered():
// active, not in the core) and checks them again (OfferedExtension). The model
// holds the extensions ticked; those they need are shown ticked and locked,
// and the server adds them (Extension::withRequirements()).
const props = withDefaults(
    defineProps<{
        extensions: ExtensionOption[];
        // Already there (a demo's): shown ticked and locked.
        installed?: string[];
        // Tick the « par défaut » ones at first (a new demo only).
        preselectDefaults?: boolean;
        // The form's errors: the first one about the extensions is shown.
        errors?: Partial<Record<string, string>>;
        idPrefix?: string;
    }>(),
    { installed: () => [], preselectDefaults: false, errors: () => ({}), idPrefix: 'extension' },
);

const chosen = defineModel<string[]>({ required: true });

if (props.preselectDefaults && chosen.value.length === 0) {
    chosen.value = props.extensions
        .filter((extension) => extension.default && !props.installed.includes(extension.value))
        .map((extension) => extension.value);
}

const bySlug = computed(
    () => new Map(props.extensions.map((extension) => [extension.value, extension])),
);

// Each extension added for others: the names of those that need it, at any depth.
const requiredBy = computed(() => {
    const needers = new Map<string, string[]>();
    const queue = chosen.value.filter((slug) => !props.installed.includes(slug));
    const seen = new Set(queue);

    while (queue.length > 0) {
        const extension = bySlug.value.get(queue.shift() as string);

        for (const required of extension?.requires ?? []) {
            if (props.installed.includes(required)) {
                continue;
            }

            const names = needers.get(required) ?? [];
            if (extension && !names.includes(extension.label)) {
                names.push(extension.label);
            }
            needers.set(required, names);

            if (!seen.has(required)) {
                seen.add(required);
                queue.push(required);
            }
        }
    }

    return needers;
});

const names = new Intl.ListFormat('fr', { type: 'conjunction' });

function isInstalled(extension: ExtensionOption): boolean {
    return props.installed.includes(extension.value);
}

function isRequired(extension: ExtensionOption): boolean {
    return requiredBy.value.has(extension.value);
}

function isLocked(extension: ExtensionOption): boolean {
    return isInstalled(extension) || isRequired(extension);
}

function toggle(extension: ExtensionOption): void {
    chosen.value = chosen.value.includes(extension.value)
        ? chosen.value.filter((value) => value !== extension.value)
        : [...chosen.value, extension.value];
}

const error = computed(
    () => Object.entries(props.errors).find(([key]) => key.startsWith('extensions'))?.[1],
);
</script>

<template>
    <div>
        <div v-for="extension in extensions" :key="extension.value" class="form-check mb-2">
            <input
                :id="`${idPrefix}-${extension.value}`"
                type="checkbox"
                class="form-check-input"
                :checked="isLocked(extension) || chosen.includes(extension.value)"
                :disabled="isLocked(extension)"
                @change="toggle(extension)"
            />
            <label :for="`${idPrefix}-${extension.value}`" class="form-check-label w-100">
                {{ extension.label }}
                <span v-if="isInstalled(extension)" class="badge text-bg-secondary ms-1">
                    {{ trans('extensions.picker.installed') }}
                </span>
                <span v-else-if="isRequired(extension)" class="badge text-bg-info ms-1">
                    {{
                        trans('extensions.picker.required_by', {
                            names: names.format(requiredBy.get(extension.value) ?? []),
                        })
                    }}
                </span>
                <span class="d-block form-text mt-0">{{ extension.description }}</span>
            </label>
        </div>
        <p v-if="extensions.length === 0" class="text-body-secondary mb-0">
            {{ trans('extensions.picker.none') }}
        </p>
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
    </div>
</template>
