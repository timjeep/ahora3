<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { Ruler, Wrench } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { updateUnits } from '@/actions/App/Http/Controllers/Settings/PreferencesController';
import PreferenceChoices from '@/components/PreferenceChoices.vue';

const page = usePage();
const unitsLabel = wTrans('nav.units');
const metricLabel = wTrans('nav.metric');
const saeLabel = wTrans('nav.sae');

function currentUnits(): string {
    return page.props.auth?.user?.units === 'sae' ? 'sae' : 'metric';
}

const selectedUnits = ref(currentUnits());

watch(
    () => page.props.auth?.user?.units,
    () => {
        selectedUnits.value = currentUnits();
    },
);

const choices = computed(() => [
    { value: 'metric', label: metricLabel.value, icon: Ruler },
    { value: 'sae', label: saeLabel.value, icon: Wrench },
]);

function selectUnits(units: string): void {
    if (units === selectedUnits.value) {
        return;
    }

    selectedUnits.value = units;

    router.patch(updateUnits.url(), { units }, {
        preserveScroll: true,
        preserveState: true,
    });
}
</script>

<template>
    <PreferenceChoices
        :label="unitsLabel"
        :selected="selectedUnits"
        :choices="choices"
        @select="selectUnits"
    />
</template>
