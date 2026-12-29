<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import CookieConsentSelector from '@/components/CookieConsentSelector.vue';
import Heading from '@/components/Heading.vue';
import LanguageSelector from '@/components/LanguageSelector.vue';
import UnitsSelector from '@/components/UnitsSelector.vue';
import { edit } from '@/routes/preferences';

const title = wTrans('nav.preferences');
const description = wTrans('nav.preferences_description');

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: wTrans('nav.preferences').value,
                href: edit(),
            },
        ],
    }),
});
</script>

<template>
    <Head :title="title" />

    <h1 class="sr-only">{{ title }}</h1>

    <div class="space-y-6">
        <Heading variant="small" :title="title" :description="description" />
        <AppearanceTabs />
        <LanguageSelector />
        <UnitsSelector />
        <CookieConsentSelector />
    </div>
</template>
