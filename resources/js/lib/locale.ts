import { router } from '@inertiajs/vue3';
import { loadLanguageAsync } from 'laravel-vue-i18n';

export function applyLocale(locale: string): void {
    if (typeof document !== 'undefined') {
        document.documentElement.lang = locale;
    }

    void loadLanguageAsync(locale);
}

export function initializeLocale(): void {
    router.on('success', (event) => {
        const locale = (event as CustomEvent).detail?.page?.props?.locale;

        if (typeof locale === 'string' && locale !== '') {
            applyLocale(locale);
        }
    });
}
