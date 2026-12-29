<script setup lang="ts">
import AppSidebarLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import CookieBanner from '@/components/CookieBanner.vue';
import Banner from '@/components/Banner.vue';
import BrandTheme from '@/components/BrandTheme.vue';
//import { loadGoogleAnalytics } from '@/lib/googleAnalytics';

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
    title?: string;
}>();

const page = usePage<{ userCountry?: string }>();
const userCountry = page.props.userCountry;
const euCountries = [
    'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
    'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
];

onMounted(() => {
    const analyticsId = import.meta.env.VITE_GA_MEASUREMENT_ID;
    if (!analyticsId) {
        return;
    }

    if (!userCountry || !euCountries.includes(userCountry)) {
        //loadGoogleAnalytics(analyticsId);

        if (typeof window.gtag === 'function') {
            window.gtag('event', 'page_view', { page_path: window.location.pathname });
        }
    }
});
</script>

<template>
    <AppSidebarLayout :breadcrumbs="breadcrumbs" :title="title">
        <template #header>
            <slot name="header" />
        </template>
        <BrandTheme />
        <Banner />
        <Head :title="title" />
        <slot />
    </AppSidebarLayout>
    <CookieBanner />
</template>
