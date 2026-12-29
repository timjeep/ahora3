<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { Ban, Cookie } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { updateCookies } from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import PreferenceChoices from '@/components/PreferenceChoices.vue';
import { storeCookieConsent, type CookieConsent } from '@/lib/cookieConsent';

const page = usePage();
const cookiesLabel = wTrans('nav.cookies');
const allLabel = wTrans('nav.cookies_all');
const requiredLabel = wTrans('nav.cookies_required');

function currentConsent(): CookieConsent | null {
    const value = page.props.auth?.user?.cookies;

    return value === 'all' || value === 'required' ? value : null;
}

const selectedConsent = ref<CookieConsent | null>(currentConsent());

watch(
    () => page.props.auth?.user?.cookies,
    () => {
        selectedConsent.value = currentConsent();
    },
);

const choices = computed(() => [
    { value: 'required', label: requiredLabel.value, icon: Ban },
    { value: 'all', label: allLabel.value, icon: Cookie },
]);

function selectConsent(cookies: string): void {
    if (cookies !== 'all' && cookies !== 'required') {
        return;
    }

    if (cookies === selectedConsent.value) {
        return;
    }

    selectedConsent.value = cookies;
    storeCookieConsent(cookies);

    router.patch(updateCookies.url(), { cookies }, {
        preserveScroll: true,
        preserveState: true,
    });
}
</script>

<template>
    <PreferenceChoices
        :label="cookiesLabel"
        :selected="selectedConsent"
        :choices="choices"
        @select="selectConsent"
    />
</template>
