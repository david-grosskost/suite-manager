<script setup lang="ts">
import { LteCard } from '@adminlte/vue';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

import PageContent from '@/Components/PageContent.vue';
</script>

<template>
    <Head :title="trans('home.title')" />

    <PageContent :title="trans('home.title')">
        <LteCard :title="trans('home.welcome.title')" theme="primary" variant="outline">
            <p class="mb-0">
                {{
                    trans(
                        $page.props.auth.can.create_demos
                            ? 'home.welcome.text'
                            : 'home.welcome.text_viewer',
                    )
                }}
            </p>
        </LteCard>
    </PageContent>
</template>
