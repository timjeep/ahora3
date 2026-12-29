<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Save, SkipBack, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import DeleteModal from '@/components/DeleteModal.vue';
import InputError from '@/components/InputError.vue';
import ReportChromeField from '@/components/ReportChromeField.vue';
import ReportChromeText from '@/components/ReportChromeText.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import Toggle from '@/components/ui/checkbox/Toggle.vue';
import Input from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { contentsPlan, reportChromeVisible } from '@/lib/reportChrome';

const props = defineProps({
    format: { type: Object, required: true },
    canEdit: { type: Boolean, default: true },
    logos: { type: Object, default: () => ({ contractor: null, client: null }) },
});

const page = usePage();
const showConfirmDelete = ref(false);
const activeTab = ref('layout');
const blank = {
    header: '',
    footer: '',
    first_page_header: '',
    distinct_first_header: false,
    front_page_enabled: false,
    front_page: '',
    front_page_photo: false,
    logo_text: '',
    cover_title: '',
    margins: { top: 16, right: 16, bottom: 16, left: 16 },
    image: { max_width: 320, max_height: 240 },
    toc: {
        enabled: false,
        title: 'Contents',
        show_page_numbers: true,
        depth: 'section',
    },
};

const sampleSections = [
    { kind: 'Site', instances: [{ label: 'Tower 1' }] },
    { kind: 'Antenna', instances: [{ label: 'Sector A' }, { label: 'Sector B' }] },
];

const form = useForm({
    name: props.format.name,
    definition: {
        ...blank,
        ...(props.format.definition ?? {}),
        margins: { ...blank.margins, ...(props.format.definition?.margins ?? {}) },
        image: { ...blank.image, ...(props.format.definition?.image ?? {}) },
        toc: { ...blank.toc, ...(props.format.definition?.toc ?? {}) },
    },
});

const previewPlan = computed(() => contentsPlan(
    sampleSections,
    form.definition.toc.depth,
    form.definition.toc.enabled,
    Boolean(form.definition.front_page_enabled),
));

const previewPages = computed(() => {
    const distinct = Boolean(form.definition.distinct_first_header);
    const toc = Boolean(form.definition.toc.enabled);
    const frontPage = Boolean(form.definition.front_page_enabled);
    const firstContentPage = frontPage ? 2 : 1;
    const pages = [];

    if (frontPage) {
        pages.push({
            id: 'front',
            label: 'Front page',
            header: '',
            showCover: true,
            showFront: true,
            toc: false,
            body: false,
            page: 1,
        });
    }

    pages.push({
        id: 'first',
        label: frontPage ? 'First content page' : 'First page',
        header: distinct ? (form.definition.first_page_header || form.definition.header) : form.definition.header,
        showCover: !frontPage,
        showFront: false,
        toc,
        body: !toc,
        page: firstContentPage,
    });

    if (distinct || toc) {
        pages.push({
            id: 'next',
            label: 'Following pages',
            header: form.definition.header,
            showCover: false,
            showFront: false,
            toc: false,
            body: true,
            page: firstContentPage + 1,
        });
    }

    return pages;
});

function previewValues(pageNumber) {
    return {
        generated_date: '5 Dec 2026',
        generated_date_time: '5 Dec 2026 16:40',
        page: String(pageNumber),
        pages: String(previewPlan.value.pages),
        task: 'Fault Recovery',
        site_name: 'North site',
        site_id: 'EL303',
        site_coordinates: '18.109600, -77.297500',
        started: '5 Dec 2026',
        completed: '5 Dec 2026',
        po_number: 'PO-22',
        scope: 'Inspect the tower',
        client: 'North client',
        cover_title: form.definition.cover_title || '',
        title: form.definition.cover_title || form.name || 'Report',
        contractor_logo: props.logos.contractor || '',
        client_logo: props.logos.client || '',
    };
}

function save() {
    form.put(`/report-formats/${props.format.id}`);
}

function back() {
    router.visit('/report-formats');
}

function remove() {
    router.delete(`/report-formats/${props.format.id}`);
}
</script>

<template>
    <AppLayout title="Report format">
        <Head :title="form.name || 'Report format'" />
        <div class="p-4 pb-28">
        <form class="mx-auto flex max-w-3xl flex-col gap-4" @submit.prevent="save">
            <h1 class="text-xl font-semibold">Report format</h1>
            <p v-if="page.props.flash?.success" class="text-sm text-green-700">{{ page.props.flash.success }}</p>
            <div class="flex flex-col gap-2">
                <Label for="format-name" class="leading-normal">Name</Label>
                <Input id="format-name" v-model="form.name" :disabled="!canEdit" />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex gap-1 border-b" role="tablist">
                <button
                    v-for="tab in [
                        { id: 'layout', label: 'Layout' },
                        { id: 'preview', label: 'Preview' },
                    ]"
                    :key="tab.id"
                    type="button"
                    role="tab"
                    class="border-b-2 px-4 py-2 text-sm font-medium"
                    :class="activeTab === tab.id ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    :aria-selected="activeTab === tab.id"
                    @click="activeTab = tab.id"
                >
                    {{ tab.label }}
                </button>
            </div>
            <Card v-if="activeTab === 'layout'">
                <CardContent class="flex flex-col gap-6 p-4">
                    <div class="flex flex-col gap-3">
                        <label class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle v-model="form.definition.front_page_enabled" label="Include a front page" />
                            Include a front page
                        </label>
                        <div class="flex flex-col gap-2">
                            <Label for="cover" class="leading-normal">Cover title</Label>
                            <Input id="cover" v-model="form.definition.cover_title" :disabled="!canEdit" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="logo" class="leading-normal">Logo text</Label>
                            <Input id="logo" v-model="form.definition.logo_text" :disabled="!canEdit" />
                        </div>
                        <ReportChromeField
                            v-if="form.definition.front_page_enabled"
                            id="front-page"
                            v-model="form.definition.front_page"
                            label="Front page"
                            :disabled="!canEdit"
                            :logos="logos"
                            tall
                        />
                        <label v-if="form.definition.front_page_enabled" class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle v-model="form.definition.front_page_photo" label="Use a task photo as the front page background" />
                            Use a task photo as the front page background
                        </label>
                        <p v-if="form.definition.front_page_enabled" class="text-muted-foreground text-xs">The front page uses logo text and this layout. Insert the Cover Title token to place the cover title. Later pages keep the header and footer. The same tokens as the header and footer can be inserted here. Select a token and use Text size to change how large it appears. A photo field marked for the front page is used as the background. If that field allows more than one photo, the first photo is used. Turn on the task photo option to use a photo even when no field is marked.</p>
                    </div>
                    <ReportChromeField id="header" v-model="form.definition.header" label="Header" :disabled="!canEdit" :logos="logos" />
                    <div class="flex flex-col gap-3">
                        <label class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle v-model="form.definition.distinct_first_header" label="Different header on the first page" />
                            Different header on the first page
                        </label>
                        <ReportChromeField
                            v-if="form.definition.distinct_first_header"
                            id="first-page-header"
                            v-model="form.definition.first_page_header"
                            label="First page header"
                            :disabled="!canEdit"
                            :logos="logos"
                        />
                        <p v-if="form.definition.distinct_first_header" class="text-muted-foreground text-xs">Later pages keep using the header above. A blank first page header uses that header too.</p>
                    </div>
                    <ReportChromeField id="footer" v-model="form.definition.footer" label="Footer" :disabled="!canEdit" :logos="logos" />
                    <div class="flex flex-col gap-3">
                        <label class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle v-model="form.definition.toc.enabled" label="Include a table of contents" />
                            Include a table of contents
                        </label>
                        <div v-if="form.definition.toc.enabled" class="flex flex-col gap-4">
                            <div class="flex flex-col gap-2">
                                <Label for="toc-title" class="leading-normal">Contents title</Label>
                                <Input id="toc-title" v-model="form.definition.toc.title" :disabled="!canEdit" />
                            </div>
                            <label class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                                <Toggle v-model="form.definition.toc.show_page_numbers" label="Show page numbers" />
                                Show page numbers
                            </label>
                            <div class="flex flex-col gap-2">
                                <Label for="toc-depth" class="leading-normal">What to list</Label>
                                <select id="toc-depth" v-model="form.definition.toc.depth" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                                    <option value="section">Sections</option>
                                    <option value="instance">Sections and items</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div v-for="edge in ['top', 'right', 'bottom', 'left']" :key="edge" class="flex flex-col gap-2">
                            <Label :for="`margin-${edge}`" class="leading-normal">Margin {{ edge }}</Label>
                            <Input :id="`margin-${edge}`" v-model.number="form.definition.margins[edge]" type="number" :disabled="!canEdit" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-2">
                            <Label for="image-width" class="leading-normal">Image max width</Label>
                            <Input id="image-width" v-model.number="form.definition.image.max_width" type="number" :disabled="!canEdit" />
                        </div>
                        <div class="flex flex-col gap-2">
                            <Label for="image-height" class="leading-normal">Image max height</Label>
                            <Input id="image-height" v-model.number="form.definition.image.max_height" type="number" :disabled="!canEdit" />
                        </div>
                    </div>
                </CardContent>
            </Card>
            <Card v-else>
                <CardTitle class="px-4 pt-4">Preview</CardTitle>
                <CardContent class="flex flex-col gap-4">
                    <p class="text-muted-foreground text-sm">Sample pages. Generated Date, Generated Date Time, page, task, site name, site id, coordinates, started, completed, PO number, scope, client, cover title, title, and logo boxes fill in on a real report. Dates follow that job’s client format. The client logo comes from that job’s client. Each section starts a new page after the contents.</p>
                    <div v-for="sheet in previewPages" :key="sheet.id" class="flex flex-col gap-2">
                        <p class="text-sm font-medium">{{ sheet.label }}</p>
                        <div
                            class="rounded-md border bg-white text-black dark:bg-white"
                            :style="{
                                paddingTop: `${form.definition.margins.top}px`,
                                paddingRight: `${form.definition.margins.right}px`,
                                paddingBottom: `${form.definition.margins.bottom}px`,
                                paddingLeft: `${form.definition.margins.left}px`,
                            }"
                        >
                            <div
                                v-if="sheet.showFront"
                                class="relative flex min-h-80 flex-col gap-3 overflow-hidden"
                                :class="form.definition.front_page_photo && 'text-white'"
                            >
                                <div v-if="form.definition.front_page_photo" class="absolute inset-0 bg-[linear-gradient(135deg,#334155,#0f172a)]" />
                                <div v-if="form.definition.front_page_photo" class="absolute inset-0 bg-black/35" />
                                <div class="relative flex flex-col gap-3">
                                    <p v-if="form.definition.logo_text" class="text-sm font-medium">{{ form.definition.logo_text }}</p>
                                    <ReportChromeText v-if="reportChromeVisible(form.definition.front_page, previewValues(sheet.page))" :text="form.definition.front_page" :values="previewValues(sheet.page)" class="block text-sm" />
                                    <p v-if="form.definition.front_page_photo" class="text-sm opacity-80">Task photo background</p>
                                </div>
                            </div>
                            <header v-else-if="(sheet.showCover && (form.definition.logo_text || form.definition.cover_title || form.name)) || reportChromeVisible(sheet.header, previewValues(sheet.page))" class="border-b border-black/10 pb-3">
                                <p v-if="sheet.showCover && form.definition.logo_text" class="text-sm font-medium">{{ form.definition.logo_text }}</p>
                                <h2 v-if="sheet.showCover" class="text-lg font-semibold">{{ form.definition.cover_title || form.name }}</h2>
                                <ReportChromeText v-if="reportChromeVisible(sheet.header, previewValues(sheet.page))" :text="sheet.header" :values="previewValues(sheet.page)" class="mt-2 block text-sm" />
                            </header>
                            <div v-if="sheet.toc" class="my-4 flex flex-col gap-2">
                                <h2 class="text-lg font-semibold">{{ form.definition.toc.title || 'Contents' }}</h2>
                                <div v-for="(entry, index) in previewPlan.entries" :key="`${entry.label}-${index}`" class="flex items-baseline gap-3 text-sm" :style="{ paddingLeft: `${entry.level}rem` }">
                                    <span class="capitalize">{{ entry.label }}</span>
                                    <span v-if="form.definition.toc.show_page_numbers" class="ml-auto text-black/60">{{ entry.page }}</span>
                                </div>
                            </div>
                            <template v-if="sheet.body">
                                <div class="my-4 rounded border border-dashed border-black/20 p-4 text-sm text-black/60">Field placement is chosen on the task.</div>
                                <div
                                    class="mb-4 flex max-w-full items-center justify-center rounded border border-dashed border-black/20 text-sm text-black/60"
                                    :style="{
                                        width: `${form.definition.image.max_width}px`,
                                        aspectRatio: `${Math.max(form.definition.image.max_width || 1, 1)} / ${Math.max(form.definition.image.max_height || 1, 1)}`,
                                    }"
                                >
                                    Photo · {{ form.definition.image.max_width }} × {{ form.definition.image.max_height }}
                                </div>
                            </template>
                            <footer v-if="reportChromeVisible(form.definition.footer, previewValues(sheet.page))" class="border-t border-black/10 pt-3 text-sm">
                                <ReportChromeText :text="form.definition.footer" :values="previewValues(sheet.page)" />
                            </footer>
                        </div>
                    </div>
                </CardContent>
            </Card>
            <div class="fixed right-0 bottom-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="submit" variant="success" :disabled="form.processing">
                        <Save class="mr-1" />Save
                    </Button>
                    <Button class="mr-2" type="button" variant="neutral" @click="back">
                        <SkipBack class="mr-1" />Back
                    </Button>
                    <Button v-if="canEdit" type="button" variant="destructive" @click="showConfirmDelete = true">
                        <Trash2 class="mr-1" />Delete
                    </Button>
                </div>
            </div>
        </form>
        </div>
    </AppLayout>
    <DeleteModal :show="showConfirmDelete" item_type="report format" :item_id="format.id" :name="form.name" @delete="remove" @close="showConfirmDelete = false" />
</template>
