<script setup lang="ts">
import { LteAppContent, LteButton, LteCard, LteModal } from '@adminlte/vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import { home } from '@/routes';
import userRoutes from '@/routes/users';
import type { Paginated, User } from '@/types/users';

const props = defineProps<{
    users: Paginated<User>;
    filters: { search: string };
}>();

const page = usePage();
const currentEmail = computed(() => page.props.auth.user?.email);

const search = ref(props.filters.search);

function submitSearch(): void {
    router.get(userRoutes.index.url(), search.value === '' ? {} : { search: search.value }, {
        preserveState: true,
        replace: true,
    });
}

function statusOf(user: User): { label: string; theme: string } {
    if (!user.is_active) {
        return { label: trans('users.status.deactivated'), theme: 'secondary' };
    }

    if (user.has_pending_invitation) {
        return { label: trans('users.status.invited'), theme: 'warning' };
    }

    return { label: trans('users.status.active'), theme: 'success' };
}

function post(url: string): void {
    router.post(url, {}, { preserveScroll: true });
}

// Deactivation is confirmed in a modal first.
const userToDeactivate = ref<User | null>(null);
const confirmOpen = computed({
    get: () => userToDeactivate.value !== null,
    set: (open: boolean) => {
        if (!open) {
            userToDeactivate.value = null;
        }
    },
});

function confirmDeactivation(): void {
    if (userToDeactivate.value) {
        post(userRoutes.deactivate.url(userToDeactivate.value.id));
        userToDeactivate.value = null;
    }
}

const pageLinks = computed(() => props.users.meta.links.filter((link) => /^\d+$/.test(link.label)));
</script>

<template>
    <div>
        <Head :title="trans('users.index.title')" />

        <LteAppContent
            :title="trans('users.index.title')"
            :breadcrumbs="[
                { label: trans('common.menu.home'), href: home.url() },
                { label: trans('users.index.title') },
            ]"
        >
            <LteCard theme="primary" variant="outline" body-class="p-0">
                <template #header>
                    <div class="d-flex flex-wrap gap-2 align-items-center w-100">
                        <form
                            class="d-flex gap-2 flex-grow-1"
                            role="search"
                            @submit.prevent="submitSearch"
                        >
                            <label for="search" class="visually-hidden">
                                {{ trans('users.index.search') }}
                            </label>
                            <input
                                id="search"
                                v-model="search"
                                type="search"
                                class="form-control"
                                :placeholder="trans('users.index.search')"
                            />
                            <LteButton type="submit" theme="secondary" outline>
                                {{ trans('users.index.search_submit') }}
                            </LteButton>
                        </form>
                        <Link :href="userRoutes.create.url()" class="btn btn-primary">
                            <i class="bi bi-person-plus me-1" aria-hidden="true"></i>
                            {{ trans('users.index.create') }}
                        </Link>
                    </div>
                </template>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('users.fields.name') }}</th>
                                <th scope="col">{{ trans('users.fields.email') }}</th>
                                <th scope="col">{{ trans('users.fields.role') }}</th>
                                <th scope="col">{{ trans('users.fields.status') }}</th>
                                <th scope="col">{{ trans('users.fields.last_login_at') }}</th>
                                <th scope="col" class="text-end">
                                    {{ trans('users.index.actions') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="user in props.users.data" :key="user.id">
                                <td>
                                    {{ user.name }}
                                    <span
                                        v-if="user.email === currentEmail"
                                        class="text-body-secondary small"
                                    >
                                        ({{ trans('users.index.you') }})
                                    </span>
                                </td>
                                <td>{{ user.email }}</td>
                                <td>{{ user.role?.label }}</td>
                                <td>
                                    <span :class="`badge text-bg-${statusOf(user).theme}`">
                                        {{ statusOf(user).label }}
                                    </span>
                                </td>
                                <td>{{ user.last_login_at ?? trans('users.index.never') }}</td>
                                <td class="text-end text-nowrap">
                                    <Link
                                        v-if="user.can.update"
                                        :href="userRoutes.edit.url(user.id)"
                                        class="btn btn-sm btn-outline-primary"
                                    >
                                        {{ trans('users.actions.edit') }}
                                    </Link>
                                    <button
                                        v-if="user.can.resend_invitation"
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary ms-1"
                                        @click="post(userRoutes.invitation.resend.url(user.id))"
                                    >
                                        {{ trans('users.actions.resend_invitation') }}
                                    </button>
                                    <button
                                        v-if="user.can.deactivate"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger ms-1"
                                        @click="userToDeactivate = user"
                                    >
                                        {{ trans('users.actions.deactivate') }}
                                    </button>
                                    <button
                                        v-if="user.can.reactivate"
                                        type="button"
                                        class="btn btn-sm btn-outline-success ms-1"
                                        @click="post(userRoutes.reactivate.url(user.id))"
                                    >
                                        {{ trans('users.actions.reactivate') }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="props.users.data.length === 0">
                                <td colspan="6" class="text-center text-body-secondary py-4">
                                    {{ trans('users.index.empty') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <template v-if="props.users.meta.last_page > 1" #footer>
                    <nav
                        class="d-flex justify-content-between align-items-center"
                        :aria-label="trans('common.pagination.label')"
                    >
                        <span class="text-body-secondary small">
                            {{
                                trans('common.pagination.summary', {
                                    from: String(props.users.meta.from ?? 0),
                                    to: String(props.users.meta.to ?? 0),
                                    total: String(props.users.meta.total),
                                })
                            }}
                        </span>
                        <ul class="pagination pagination-sm mb-0">
                            <li
                                v-for="link in pageLinks"
                                :key="link.label"
                                class="page-item"
                                :class="{ active: link.active }"
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    class="page-link"
                                    preserve-scroll
                                    :aria-current="link.active ? 'page' : undefined"
                                >
                                    {{ link.label }}
                                </Link>
                            </li>
                        </ul>
                    </nav>
                </template>
            </LteCard>
        </LteAppContent>

        <LteModal
            v-model="confirmOpen"
            :title="trans('users.actions.deactivate')"
            theme="danger"
            centered
        >
            <p class="mb-0">
                {{
                    trans('users.actions.confirm_deactivate', {
                        name: userToDeactivate?.name ?? '',
                    })
                }}
            </p>
            <template #footer="{ close }">
                <button type="button" class="btn btn-outline-secondary" @click="close">
                    {{ trans('users.actions.cancel') }}
                </button>
                <button type="button" class="btn btn-danger" @click="confirmDeactivation">
                    {{ trans('users.actions.deactivate') }}
                </button>
            </template>
        </LteModal>
    </div>
</template>
