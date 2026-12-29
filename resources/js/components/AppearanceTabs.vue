<script setup lang="ts">
import { Monitor, Moon, Sun } from 'lucide-vue-next';
import { wTrans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import type { Appearance } from '@/types';

const { appearance, updateAppearance } = useAppearance();
const themeLabel = wTrans('nav.theme');
const lightLabel = wTrans('settings.light');
const darkLabel = wTrans('settings.dark');
const systemLabel = wTrans('settings.system');

const tabs = computed<{ value: Appearance; Icon: typeof Sun; label: string }[]>(() => [
    { value: 'light', Icon: Sun, label: lightLabel.value },
    { value: 'dark', Icon: Moon, label: darkLabel.value },
    { value: 'system', Icon: Monitor, label: systemLabel.value },
]);
</script>

<template>
    <div class="space-y-2">
        <p class="text-sm font-medium">{{ themeLabel }}</p>
        <div class="inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800" role="group" :aria-label="themeLabel">
            <button
                v-for="{ value, Icon, label } in tabs"
                :key="value"
                type="button"
                @click="updateAppearance(value)"
                :class="[
                    'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                    appearance === value
                        ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                        : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                ]"
            >
                <component :is="Icon" class="-ml-1 h-4 w-4" />
                <span class="ml-1.5 text-sm">{{ label }}</span>
            </button>
        </div>
    </div>
</template>
