<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { router, useHttp } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, onMounted, ref } from 'vue';

import profileRoutes from '@/routes/profile';

// « Notifications » of "Mon profil": push notifications on this browser
// (public/push-worker.js shows them), and how many browsers receive them.
const props = defineProps<{
    publicKey: string | null;
    subscriptions: number;
}>();

type State = 'checking' | 'unsupported' | 'not_configured' | 'denied' | 'enabled' | 'disabled';

const WORKER = '/push-worker.js';

const state = ref<State>('checking');
const count = ref(props.subscriptions);
const http = useHttp<{ endpoint: string }, { message: string; subscriptions: number }>({
    endpoint: '',
});

const supported =
    typeof window !== 'undefined' &&
    window.isSecureContext &&
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

const busy = computed(() => http.processing || state.value === 'checking');

onMounted(async () => {
    if (!supported) {
        state.value = 'unsupported';
    } else if (props.publicKey === null) {
        state.value = 'not_configured';
    } else if (Notification.permission === 'denied') {
        state.value = 'denied';
    } else {
        state.value = (await currentSubscription()) !== null ? 'enabled' : 'disabled';
    }
});

async function currentSubscription(): Promise<PushSubscription | null> {
    const registration = await navigator.serviceWorker.getRegistration(WORKER);

    return (await registration?.pushManager.getSubscription()) ?? null;
}

// The VAPID public key, URL-safe base64, as the bytes PushManager expects.
function keyBytes(key: string): Uint8Array<ArrayBuffer> {
    const base64 = (key + '='.repeat((4 - (key.length % 4)) % 4))
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = atob(base64);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

async function enable(): Promise<void> {
    if (props.publicKey === null) {
        return;
    }

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        state.value = permission === 'denied' ? 'denied' : 'disabled';

        return;
    }

    try {
        const registration = await navigator.serviceWorker.register(WORKER);
        await navigator.serviceWorker.ready;
        // A subscription made with other keys would be refused: start afresh.
        await (await registration.pushManager.getSubscription())?.unsubscribe();
        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: keyBytes(props.publicKey),
        });
        const encodings = PushManager.supportedContentEncodings ?? [];

        const result = await http
            .transform(() => ({
                ...subscription.toJSON(),
                content_encoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
            }))
            .post(profileRoutes.push.store.url());
        count.value = result.subscriptions;
        state.value = 'enabled';
        router.flash(() => ({ success: result.message }));
    } catch {
        state.value = (await currentSubscription()) !== null ? 'enabled' : 'disabled';
        router.flash(() => ({ error: trans('profile.push.failed') }));
    }
}

async function disable(): Promise<void> {
    try {
        const subscription = await currentSubscription();
        if (subscription !== null) {
            const endpoint = subscription.endpoint;
            await subscription.unsubscribe();
            const result = await http
                .transform(() => ({ endpoint }))
                .delete(profileRoutes.push.destroy.url());
            count.value = result.subscriptions;
            router.flash(() => ({ success: result.message }));
        }
        state.value = 'disabled';
    } catch {
        router.flash(() => ({ error: trans('profile.push.failed') }));
    }
}
</script>

<template>
    <LteCard :title="trans('profile.cards.notifications')" icon="bi-bell" class="h-100">
        <template #tools>
            <button
                v-if="state === 'enabled'"
                type="button"
                class="btn btn-outline-secondary"
                :disabled="busy"
                @click="disable"
            >
                {{ trans('profile.push.disable') }}
            </button>
            <button
                v-else-if="state === 'disabled'"
                type="button"
                class="btn btn-outline-primary"
                :disabled="busy"
                @click="enable"
            >
                {{ trans('profile.push.enable') }}
            </button>
        </template>

        <p class="mb-2">{{ trans('profile.push.intro') }}</p>
        <p class="mb-1">
            <strong>{{ trans('profile.push.this_browser') }}</strong>
            <span v-if="state === 'enabled'" class="badge text-bg-success ms-1">
                {{ trans('profile.push.state.enabled') }}
            </span>
            <span v-else-if="state !== 'checking'" class="badge text-bg-secondary ms-1">
                {{ trans(`profile.push.state.${state}`) }}
            </span>
        </p>
        <p class="mb-0 text-body-secondary">
            {{ transChoice('profile.push.count', count) }}
        </p>
    </LteCard>
</template>
