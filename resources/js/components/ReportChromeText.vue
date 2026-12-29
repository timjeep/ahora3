<script setup>
import { computed } from 'vue';

import { reportChromeHtml } from '@/lib/reportChrome';

const props = defineProps({
    text: { type: String, default: '' },
    values: { type: Object, default: () => ({}) },
});

const html = computed(() => reportChromeHtml(props.text, props.values));
</script>

<template>
    <div class="report-chrome" v-html="html" />
</template>

<style>
.report-chrome p {
    margin: 0;
    min-height: 1.25em;
}

.report-chrome p + p {
    margin-top: 0.25rem;
}

.report-chrome h1,
.report-chrome h2,
.report-chrome h3 {
    margin: 0.25rem 0;
    font-weight: 600;
}

.report-chrome h1 {
    font-size: 1.5rem;
}

.report-chrome h2 {
    font-size: 1.25rem;
}

.report-chrome ul,
.report-chrome ol {
    margin: 0.25rem 0;
    padding-left: 1.25rem;
}

.report-chrome hr {
    margin: 0.5rem 0;
    border-color: currentColor;
    opacity: 0.25;
}

.report-chrome-table {
    width: 100%;
    margin: 0.5rem 0;
    border-collapse: collapse;
}

.report-chrome-table td,
.report-chrome-table th {
    padding: 0.25rem 0.5rem;
    vertical-align: top;
}

.report-chrome-table[data-borders='on'] td,
.report-chrome-table[data-borders='on'] th {
    border: 1px solid currentColor;
}

.report-chrome-table[data-borders='off'] td,
.report-chrome-table[data-borders='off'] th {
    border: 0;
}

.report-chrome-table th {
    font-weight: 600;
}

.report-chrome-logo {
    display: inline-block;
    height: 2rem;
    max-width: 8rem;
    margin: 0 0.125rem;
    object-fit: contain;
    vertical-align: middle;
}

.report-chrome-logo-missing {
    display: inline-block;
    margin: 0 0.125rem;
    border: 1px dashed currentColor;
    border-radius: 0.375rem;
    padding: 0.125rem 0.375rem;
    font-size: 0.75rem;
    line-height: 1rem;
    vertical-align: middle;
}
</style>
