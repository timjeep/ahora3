<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { Flag } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { update } from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import PreferenceChoices from '@/components/PreferenceChoices.vue';
import { applyLocale } from '@/lib/locale';

const page = usePage();
const languageLabel = wTrans('nav.language');
const selectedLocale = ref(typeof page.props.locale === 'string' ? page.props.locale : 'en');

watch(
    () => page.props.locale,
    (locale) => {
        if (typeof locale === 'string' && locale !== '') {
            selectedLocale.value = locale;
        }
    },
);

const supportedLocales = computed(() => {
    const locales = page.props.supported_locales;

    return Array.isArray(locales) ? locales.filter((locale): locale is string => typeof locale === 'string') : [];
});

const localeNames = computed(() => {
    const names = page.props.locale_names;

    return names && typeof names === 'object' ? (names as Record<string, string>) : {};
});

const choices = computed(() => supportedLocales.value.map((locale) => ({
    value: locale,
    label: localeNames.value[locale] ?? locale,
})));

function selectLocale(locale: string): void {
    if (locale === selectedLocale.value) {
        return;
    }

    selectedLocale.value = locale;
    applyLocale(locale);

    router.patch(update.url(), { locale }, {
        preserveScroll: true,
        preserveState: true,
    });
}
</script>

<template>
    <PreferenceChoices
        :label="languageLabel"
        :selected="selectedLocale"
        :choices="choices"
        :icon="Flag"
        @select="selectLocale"
    />
</template>
