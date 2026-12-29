<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';

import ReportChromeText from '@/components/ReportChromeText.vue';
import { Button } from '@/components/ui/button';
import { contentsPlan, reportChromeVisible } from '@/lib/reportChrome';
import { reportFlowAlignClass, reportPhotoSlotStyle, reportValueAlignClass, sharedPhotoRuns } from '@/lib/reportStyle';
import AppLayout from '@/layouts/AppLayout.vue';

const props = defineProps({
    job: { type: Object, required: true },
    sections: { type: Array, default: () => [] },
    reports: { type: Array, default: () => [] },
    canApprove: { type: Boolean, default: false },
    canGenerate: { type: Boolean, default: false },
    hasPdf: { type: Boolean, default: false },
    logos: { type: Object, default: () => ({ contractor: null, client: null }) },
});

const page = usePage();
const activeIndex = ref(0);
const current = computed(() => props.reports[activeIndex.value] ?? {
    name: props.job.name,
    format: {},
    sections: props.sections,
});
const pdfReady = computed(() => Boolean(current.value.pdf_url));
const waitingForPdf = computed(() => (
    ['generated', 'approved', 'refused'].includes(props.job.report_status) && !props.hasPdf
));
const generateLabel = computed(() => (props.hasPdf ? 'Regenerate' : (waitingForPdf.value ? 'Generating…' : 'Generate')));
let pdfPoll = null;

function stopPdfPoll() {
    if (pdfPoll) {
        clearInterval(pdfPoll);
        pdfPoll = null;
    }
}

watch(waitingForPdf, (waiting) => {
    stopPdfPoll();
    if (!waiting) {
        return;
    }

    let attempts = 0;
    pdfPoll = setInterval(() => {
        attempts += 1;
        router.reload({ only: ['job', 'reports', 'hasPdf', 'sections'] });
        if (attempts >= 15) {
            stopPdfPoll();
        }
    }, 2000);
}, { immediate: true });

onUnmounted(stopPdfPoll);
const format = computed(() => current.value.format ?? {});
const coverPhoto = computed(() => current.value.cover_photo || '');
const toc = computed(() => ({
    enabled: false,
    title: 'Contents',
    show_page_numbers: true,
    depth: 'section',
    ...(format.value.toc ?? {}),
}));
const plan = computed(() => contentsPlan(
    current.value.sections ?? [],
    toc.value.depth,
    Boolean(toc.value.enabled),
    Boolean(format.value.front_page_enabled),
));

const chromeValues = computed(() => ({
    generated_date: new Date().toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }),
    generated_date_time: current.value.chrome?.generated_date_time || '',
    page: '1',
    pages: String(plan.value.pages),
    task: current.value.name || props.job.name || '',
    site_name: props.job.site?.name ?? '',
    site_id: props.job.site?.identifier ?? '',
    site_coordinates: siteCoordinates(props.job.site),
    started: current.value.chrome?.started || '',
    completed: current.value.chrome?.completed || '',
    po_number: props.job.po_number ?? '',
    scope: props.job.scope ?? '',
    client: props.job.client?.name ?? '',
    cover_title: format.value.cover_title || '',
    title: format.value.cover_title || current.value.name || props.job.name || '',
    contractor_logo: props.logos.contractor || '',
    client_logo: props.logos.client || '',
    ...(current.value.chrome ?? {}),
    page: '1',
    pages: String(plan.value.pages),
    contractor_logo: props.logos.contractor || '',
    client_logo: props.logos.client || '',
}));

function siteCoordinates(site) {
    if (site?.latitude == null || site?.longitude == null || site.latitude === '' || site.longitude === '') {
        return '';
    }

    return `${Number(site.latitude).toFixed(6)}, ${Number(site.longitude).toFixed(6)}`;
}

const headerSource = computed(() => {
    if (format.value.distinct_first_header && format.value.first_page_header) {
        return format.value.first_page_header;
    }

    return format.value.header ?? '';
});

function printReport() {
    window.print();
}

function layoutRows(instance) {
    if (instance.outline?.length) {
        const rows = [];
        const pushHeading = (id, title, level) => {
            if (String(title ?? '').trim() === '') {
                return;
            }
            rows.push({ id: `${id}-heading`, heading: title, level });
        };
        const appendOutline = (node, level) => {
            pushHeading(node.id, node.title, level);
            (node.rows ?? []).forEach((row) => {
                rows.push(level ? { ...row, level } : row);
            });
            (node.sections ?? []).forEach((child) => appendOutline(child, level + 1));
        };
        instance.outline.forEach((node) => appendOutline(node, 0));

        return rows;
    }

    if (instance.layout?.length) {
        return instance.layout;
    }

    return [{ id: 'all', blocks: instance.blocks ?? [] }];
}

function rowItems(row) {
    const runs = sharedPhotoRuns(row.blocks ?? []);
    const items = [];
    (row.blocks ?? []).forEach((block) => {
        const run = runs.find((item) => item.blocks[0].id === block.id);
        if (run) {
            items.push({ kind: 'flow', key: run.id, run });

            return;
        }
        if (runs.some((item) => item.blocks.some((member) => member.id === block.id))) {
            return;
        }
        items.push({ kind: 'block', key: block.id, block });
    });

    return items;
}

function flowFiles(run) {
    return run.blocks.flatMap((block) => (block.media ?? []).map((file) => ({
        ...file,
        caption: block.reportStyle?.label === 'none' ? '' : block.label,
    })));
}

function photoFrame(style) {
    const slot = reportPhotoSlotStyle(
        style?.photoColumns ?? style?.columns,
        format.value.image?.max_width ?? 320,
        style?.photoRatio ?? style?.ratio,
        format.value.image?.max_height ?? 240,
    );

    return {
        box: { width: slot.width, maxWidth: slot.maxWidth },
        frame: { aspectRatio: slot.aspectRatio },
    };
}

function display(block) {
    if (block.display) {
        return block.display;
    }
    const value = block.value;
    if (!value) {
        return '';
    }
    if (typeof value === 'string') {
        return value;
    }
    if (value.text !== undefined) {
        return value.text;
    }
    if (value.option !== undefined) {
        return value.option;
    }
    if (value.checked !== undefined) {
        return value.checked ? 'Yes' : 'No';
    }
    if (value.rows) {
        return value.rows.map((row) => row.join(' | ')).join('; ');
    }

    return '';
}
</script>

<template>
    <AppLayout title="Report">
        <Head :title="`Report ${job.name}`" />
        <div
            class="report-sheet mx-auto flex max-w-3xl flex-col gap-4 p-6"
            :style="{
                paddingTop: `${format.margins?.top ?? 24}px`,
                paddingRight: `${format.margins?.right ?? 24}px`,
                paddingBottom: `${format.margins?.bottom ?? 24}px`,
                paddingLeft: `${format.margins?.left ?? 24}px`,
            }"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
                <h1 class="text-xl font-semibold">{{ job.name }}</h1>
                <div class="flex gap-2">
                    <Button v-if="canGenerate" type="button" variant="outline" @click="router.post(`/job/${job.id}/report`)">{{ generateLabel }}</Button>
                    <Button v-if="canApprove" type="button" @click="router.post(`/job/${job.id}/approve`)">Approve</Button>
                    <Button v-if="canApprove" type="button" variant="outline" @click="router.post(`/job/${job.id}/refuse`)">Refuse</Button>
                    <Button v-if="pdfReady" type="button" variant="outline" as-child>
                        <a :href="current.pdf_url" target="_blank" rel="noopener noreferrer">Download PDF</a>
                    </Button>
                    <Button type="button" variant="outline" @click="printReport">Print</Button>
                </div>
            </div>
            <div v-if="reports.length > 1" class="flex flex-wrap gap-2 print:hidden">
                <Button
                    v-for="(report, index) in reports"
                    :key="report.id ?? index"
                    type="button"
                    size="sm"
                    :variant="index === activeIndex ? 'default' : 'outline'"
                    @click="activeIndex = index"
                >
                    {{ report.name }}
                </Button>
            </div>
            <p class="text-muted-foreground text-sm">
                {{ job.site?.name }}
                <span v-if="job.client"> · {{ job.client.name }}</span>
                · {{ job.report_status || 'not generated' }}
            </p>
            <section
                v-if="format.front_page_enabled"
                class="report-front-page relative flex min-h-[70vh] flex-col gap-4 overflow-hidden border-b pb-6"
                :class="coverPhoto && 'text-white'"
            >
                <div v-if="coverPhoto" class="absolute inset-0 bg-cover bg-center" :style="{ backgroundImage: `url('${coverPhoto}')` }" />
                <div v-if="coverPhoto" class="absolute inset-0 bg-black/45" />
                <div class="relative flex flex-col gap-4">
                    <p v-if="format.logo_text" class="text-sm font-medium">{{ format.logo_text }}</p>
                    <ReportChromeText v-if="reportChromeVisible(format.front_page, chromeValues)" :text="format.front_page || ''" :values="chromeValues" class="block text-sm" />
                </div>
            </section>
            <header v-if="!format.front_page_enabled && (format.logo_text || format.cover_title || reportChromeVisible(headerSource, chromeValues))" class="border-b pb-3">
                <p v-if="format.logo_text" class="text-sm font-medium">{{ format.logo_text }}</p>
                <h2 v-if="format.cover_title" class="text-lg font-semibold">{{ format.cover_title }}</h2>
                <ReportChromeText v-if="reportChromeVisible(headerSource, chromeValues)" :text="headerSource" :values="chromeValues" class="mt-2 block text-sm" />
            </header>
            <header v-else-if="format.front_page_enabled && reportChromeVisible(headerSource, chromeValues)" class="border-b pb-3">
                <ReportChromeText :text="headerSource" :values="chromeValues" class="block text-sm" />
            </header>
            <nav v-if="toc.enabled && plan.entries.length" class="flex flex-col gap-2">
                <h2 class="text-lg font-semibold">{{ toc.title || 'Contents' }}</h2>
                <div v-for="(entry, index) in plan.entries" :key="`${entry.label}-${index}`" class="flex items-baseline gap-3 text-sm" :style="{ paddingLeft: `${entry.level}rem` }">
                    <span class="capitalize">{{ entry.label }}</span>
                    <span v-if="toc.show_page_numbers" class="text-muted-foreground ml-auto">{{ entry.page }}</span>
                </div>
            </nav>
            <p v-if="page.props.flash?.success" class="text-sm text-green-700 print:hidden">{{ page.props.flash.success }}</p>
            <h2 v-if="reports.length" class="text-lg font-semibold">{{ current.name }}</h2>
            <section v-for="(section, index) in current.sections" :key="index" class="flex flex-col gap-4">
                <h2 class="text-lg font-semibold capitalize">{{ section.kind }}</h2>
                <article v-for="(instance, instanceIndex) in section.instances" :key="instanceIndex" class="rounded-md border p-4">
                    <h3 class="mb-3 font-medium">{{ instance.label }}</h3>
                    <div class="flex flex-col gap-3">
                        <div v-for="row in layoutRows(instance)" :key="row.id">
                        <h4 v-if="row.heading !== undefined" class="text-base font-semibold" :style="{ marginLeft: `${row.level || 0}rem` }">{{ row.heading }}</h4>
                        <div v-else class="flex flex-wrap items-stretch" :style="{ marginLeft: `${row.level || 0}rem`, containerType: 'inline-size' }">
                        <div
                            v-for="item in rowItems(row)"
                            :key="item.key"
                            class="min-w-0 px-1"
                            :style="{ width: `${item.kind === 'flow' ? item.run.width : (item.block.reportStyle?.width || 100)}%` }"
                        >
                        <div v-if="item.kind === 'flow'" class="h-full rounded-md border px-3 py-2">
                            <div
                                v-if="flowFiles(item.run).length"
                                class="flex flex-wrap items-start gap-2"
                                :class="item.run.layout === 'flow' ? reportFlowAlignClass(item.run.align) : ''"
                                style="container-type: inline-size"
                            >
                                <div v-for="file in flowFiles(item.run)" :key="file.id" class="min-w-0" :style="photoFrame(item.run).box">
                                    <component
                                        :is="file.original_url ? 'a' : 'span'"
                                        :href="file.original_url || undefined"
                                        :target="file.original_url ? '_blank' : undefined"
                                        :rel="file.original_url ? 'noopener noreferrer' : undefined"
                                        class="block overflow-hidden rounded-md"
                                        :style="photoFrame(item.run).frame"
                                        :aria-label="file.original_url ? `Open larger ${file.name || file.caption}` : undefined"
                                    >
                                        <img
                                            :src="file.url"
                                            :alt="file.name || file.caption"
                                            class="h-full w-full"
                                            :class="item.run.layout === 'grid' ? 'object-cover' : 'object-contain'"
                                        />
                                    </component>
                                    <p v-if="file.caption" class="text-muted-foreground mt-1 text-xs">{{ file.caption }}</p>
                                </div>
                            </div>
                            <template v-else>
                                <p v-for="block in item.run.blocks" :key="block.id">{{ display(block) }}</p>
                            </template>
                        </div>
                        <div
                            v-else
                            class="h-full rounded-md border px-3 py-2"
                            :class="[
                                item.block.reportStyle?.textSize === 'lg' ? 'text-lg' : item.block.reportStyle?.textSize === 'sm' ? 'text-sm' : 'text-base',
                                item.block.reportStyle?.tone === 'muted' ? 'text-muted-foreground' : '',
                                item.block.reportStyle?.tone === 'accent' ? 'border-l-4 border-l-primary' : '',
                            ]"
                        >
                            <div :class="item.block.reportStyle?.label === 'left' ? 'flex items-start gap-3' : 'flex flex-col gap-1'">
                                <div
                                    v-if="item.block.reportStyle?.label !== 'none'"
                                    class="text-muted-foreground text-xs"
                                    :class="item.block.reportStyle?.label === 'left' ? 'w-28 shrink-0 pt-0.5' : ''"
                                >
                                    {{ item.block.label }}
                                </div>
                                <div class="min-w-0 flex-1" :class="reportValueAlignClass(item.block.reportStyle?.align)">
                                    <div
                                        v-if="item.block.media?.length"
                                        class="flex flex-wrap items-start gap-2"
                                        :class="item.block.reportStyle?.photoLayout === 'flow' ? reportFlowAlignClass(item.block.reportStyle?.align) : ''"
                                        style="container-type: inline-size"
                                    >
                                        <div
                                            v-for="file in item.block.media"
                                            :key="file.id"
                                            class="min-w-0"
                                            :style="photoFrame(item.block.reportStyle).box"
                                        >
                                            <component
                                                :is="file.original_url ? 'a' : 'span'"
                                                :href="file.original_url || undefined"
                                                :target="file.original_url ? '_blank' : undefined"
                                                :rel="file.original_url ? 'noopener noreferrer' : undefined"
                                                class="block overflow-hidden rounded-md"
                                                :style="photoFrame(item.block.reportStyle).frame"
                                                :aria-label="file.original_url ? `Open larger ${file.name || item.block.label}` : undefined"
                                            >
                                                <img
                                                    :src="file.url"
                                                    :alt="file.name || item.block.label"
                                                    class="h-full w-full"
                                                    :class="item.block.reportStyle?.photoLayout === 'grid' ? 'object-cover' : 'object-contain'"
                                                />
                                            </component>
                                        </div>
                                    </div>
                                    <div v-else>{{ display(item.block) }}</div>
                                </div>
                            </div>
                        </div>
                        </div>
                        </div>
                        </div>
                    </div>
                </article>
            </section>
            <footer v-if="reportChromeVisible(format.footer, chromeValues)" class="border-t pt-3 text-sm">
                <ReportChromeText :text="format.footer || ''" :values="chromeValues" />
            </footer>
        </div>
    </AppLayout>
</template>

<style>
@media print {
    .report-front-page {
        break-after: page;
        page-break-after: always;
    }
}
</style>
