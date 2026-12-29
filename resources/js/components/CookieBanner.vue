<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { Ban, Cookie } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import { updateCookies } from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import { Button } from '@/components/ui/button';
import { readCookieConsent, storeCookieConsent, type CookieConsent } from '@/lib/cookieConsent';
import { cookies as cookiesPolicy } from '@/routes/policies';
import { loadGoogleAnalytics } from '@/utils/analytics';

const page = usePage<{ userCountry?: string }>();
const message = wTrans('nav.cookies_banner');
const learnMoreLabel = wTrans('nav.cookies_learn_more');
const requiredLabel = wTrans('nav.cookies_required');
const allLabel = wTrans('nav.cookies_all');
const dismissed = ref(false);
const ready = ref(false);
const browserChoice = ref<CookieConsent | null>(null);

const euCountries = [
    'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
    'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
];

const savedChoice = computed<CookieConsent | null>(() => {
    const value = page.props.auth?.user?.cookies;

    return value === 'all' || value === 'required' ? value : null;
});

const visible = computed(() => {
    if (dismissed.value) {
        return false;
    }

    if (page.props.auth?.user) {
        return savedChoice.value === null;
    }

    if (!ready.value) {
        return false;
    }

    return browserChoice.value === null;
});

function enableAnalytics(): void {
    const analyticsId = import.meta.env.VITE_GA_MEASUREMENT_ID;
    const userCountry = page.props.userCountry;

    if (!analyticsId || !userCountry || !euCountries.includes(userCountry)) {
        return;
    }

    loadGoogleAnalytics(analyticsId);

    if (typeof window.gtag === 'function') {
        window.gtag('event', 'page_view', { page_path: window.location.pathname });
    }
}

function choose(choice: CookieConsent): void {
    storeCookieConsent(choice);
    browserChoice.value = choice;
    dismissed.value = true;

    if (choice === 'all') {
        enableAnalytics();
    }

    if (!page.props.auth?.user) {
        return;
    }

    router.patch(updateCookies.url(), { cookies: choice }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => {
            dismissed.value = false;
        },
    });
}

onMounted(() => {
    browserChoice.value = readCookieConsent();
    ready.value = true;

    if (page.props.auth?.user && savedChoice.value === null && browserChoice.value) {
        choose(browserChoice.value);
    }
});
</script>

<template>
    <div
        v-if="visible"
        class="fixed inset-x-0 bottom-0 z-50 border-t bg-white p-4 dark:border-neutral-700 dark:bg-neutral-900"
    >
        <div class="mx-auto flex max-w-5xl flex-col items-start justify-between gap-4 md:flex-row md:items-center">
            <p class="text-sm text-neutral-700 dark:text-neutral-200">
                {{ message }}
                <Link :href="cookiesPolicy.url()" class="underline">{{ learnMoreLabel }}</Link>.
            </p>
            <div class="flex gap-2">
                <Button type="button" variant="secondary" @click="choose('required')">
                    <Ban />
                    {{ requiredLabel }}
                </Button>
                <Button type="button" @click="choose('all')">
                    <Cookie />
                    {{ allLabel }}
                </Button>
            </div>
        </div>
    </div>
</template>
