<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import draggable from 'vuedraggable';
import { computed, ref } from 'vue';
import {
    Antenna,
    Camera,
    Calendar,
    CheckSquare,
    ChevronRight,
    GripVertical,
    Hash,
    ImagePlus,
    List,
    ListOrdered,
    Minus,
    Plus,
    Radio as RadioIcon,
    Table2,
    Trash2,
    Type,
} from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { dashboard } from '@/routes';
import { prototype as reportBuilderPrototype } from '@/routes/report-builder';
import { cn } from '@/lib/utils';
import type { Component } from 'vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Report builder (prototype)', href: reportBuilderPrototype.url() },
        ],
    },
});

type FieldType =
    | 'text'
    | 'number'
    | 'boolean'
    | 'select'
    | 'date'
    | 'photo'
    | 'photo_set'
    | 'static'
    | 'table';

type ReportTone = 'default' | 'muted' | 'accent';

type CanvasBlock = {
    id: string;
    type: FieldType;
    label: string;
    reportStyle?: {
        textSize: 'sm' | 'base' | 'lg';
        width: 'full' | 'half';
        tone: ReportTone;
    };
};

type FormPage = {
    id: string;
    /** Optional — shown in mobile jump nav and step headers */
    title: string;
    blocks: CanvasBlock[];
};

type PaletteItem = {
    type: FieldType;
    label: string;
    icon: Component;
    description: string;
};

const DND_FORM = 'form-builder';
const DND_REPORT = 'report-layout';

const paletteItems = ref<PaletteItem[]>([
    { type: 'text', label: 'Short text', description: 'Single line', icon: Type },
    { type: 'number', label: 'Number', description: 'Numeric value', icon: Hash },
    { type: 'boolean', label: 'Yes / No', description: 'Checkbox or toggle', icon: CheckSquare },
    { type: 'select', label: 'Single select', description: 'Pick one option', icon: List },
    { type: 'date', label: 'Date / time', description: 'When work was done', icon: Calendar },
    { type: 'photo', label: 'Photo', description: 'One image', icon: Camera },
    { type: 'photo_set', label: 'Photo set', description: 'Multiple images', icon: ImagePlus },
    { type: 'static', label: 'Label / note', description: 'Read-only on mobile', icon: Minus },
    { type: 'table', label: 'Table / matrix', description: 'Rows and columns', icon: Table2 },
]);

function newPage(): FormPage {
    return { id: crypto.randomUUID(), title: '', blocks: [] };
}

const sitePages = ref<FormPage[]>([newPage()]);
const antennaPages = ref<FormPage[]>([newPage()]);
const radioPages = ref<FormPage[]>([newPage()]);

/** Report lists share block objects with the form after sync */
const reportSite = ref<CanvasBlock[]>([]);
const reportAntenna = ref<CanvasBlock[]>([]);
const reportRadio = ref<CanvasBlock[]>([]);

const activeTab = ref<'form' | 'report'>('form');

function cloneField(original: PaletteItem): CanvasBlock {
    return {
        id: crypto.randomUUID(),
        type: original.type,
        label: original.label,
        reportStyle: defaultReportStyle(),
    };
}

function defaultReportStyle(): CanvasBlock['reportStyle'] {
    return { textSize: 'base', width: 'full', tone: 'default' };
}

function iconForType(type: FieldType): Component {
    const map: Record<FieldType, Component> = {
        text: Type,
        number: Hash,
        boolean: CheckSquare,
        select: List,
        date: Calendar,
        photo: Camera,
        photo_set: ImagePlus,
        static: Minus,
        table: Table2,
    };
    return map[type] ?? Type;
}

function flattenPages(pages: FormPage[]): CanvasBlock[] {
    return pages.flatMap((p) => p.blocks);
}

function syncReportFromForm() {
    reportSite.value = flattenPages(sitePages.value);
    reportAntenna.value = flattenPages(antennaPages.value);
    reportRadio.value = flattenPages(radioPages.value);
}

const selectedId = ref<string | null>(null);

function everyFormPage(): FormPage[] {
    return [...sitePages.value, ...antennaPages.value, ...radioPages.value];
}

const selectedBlock = computed(() => {
    const id = selectedId.value;
    if (!id) {
        return null;
    }
    const fromForm = everyFormPage()
        .flatMap((p) => p.blocks)
        .find((b) => b.id === id);
    if (fromForm) {
        return fromForm;
    }
    return (
        reportSite.value.find((b) => b.id === id) ??
        reportAntenna.value.find((b) => b.id === id) ??
        reportRadio.value.find((b) => b.id === id) ??
        null
    );
});

function selectBlock(id: string, evt: Event) {
    evt.stopPropagation();
    selectedId.value = id;
}

function clearSelection() {
    selectedId.value = null;
}

const inspectorContext = computed(() => {
    const id = selectedId.value;
    if (!id) {
        return null as string | null;
    }
    if (activeTab.value === 'form') {
        const sp = sitePages.value.find((p) => p.blocks.some((b) => b.id === id));
        if (sp) {
            return `Site · ${pageJumpLabel(sp)}`;
        }
        const ap = antennaPages.value.find((p) => p.blocks.some((b) => b.id === id));
        if (ap) {
            return `Antenna (repeat) · ${pageJumpLabel(ap)}`;
        }
        const rp = radioPages.value.find((p) => p.blocks.some((b) => b.id === id));
        if (rp) {
            return `Radio (repeat) · ${pageJumpLabel(rp)}`;
        }
    } else {
        if (reportSite.value.some((b) => b.id === id)) {
            return 'Report · Site';
        }
        if (reportAntenna.value.some((b) => b.id === id)) {
            return 'Report · Antenna';
        }
        if (reportRadio.value.some((b) => b.id === id)) {
            return 'Report · Radio';
        }
    }
    return null;
});

function pageJumpLabel(page: FormPage): string {
    return page.title.trim() || 'Untitled page';
}

function pageAnchor(prefix: string, pageId: string): string {
    return `${prefix}-page-${pageId}`;
}

function scrollToPage(anchorId: string) {
    document.getElementById(anchorId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function addSitePage() {
    sitePages.value.push(newPage());
}
function addAntennaPage() {
    antennaPages.value.push(newPage());
}
function addRadioPage() {
    radioPages.value.push(newPage());
}

function removeSitePage(pageId: string) {
    mergeRemovePage(sitePages, pageId);
}
function removeAntennaPage(pageId: string) {
    mergeRemovePage(antennaPages, pageId);
}
function removeRadioPage(pageId: string) {
    mergeRemovePage(radioPages, pageId);
}

function mergeRemovePage(pagesRef: { value: FormPage[] }, pageId: string) {
    const pages = pagesRef.value;
    const idx = pages.findIndex((p) => p.id === pageId);
    if (idx === -1 || pages.length <= 1) {
        return;
    }
    const removed = pages[idx];
    const targetIdx = idx === 0 ? 1 : idx - 1;
    pages[targetIdx].blocks.push(...removed.blocks);
    pages.splice(idx, 1);
}

function updateSelectedLabel(value: string | number) {
    const block = selectedBlock.value;
    if (!block) {
        return;
    }
    block.label = String(value);
}

function applyReportStyle<K extends keyof NonNullable<CanvasBlock['reportStyle']>>(
    key: K,
    value: NonNullable<CanvasBlock['reportStyle']>[K],
) {
    const block = selectedBlock.value;
    if (!block) {
        return;
    }
    if (!block.reportStyle) {
        block.reportStyle = defaultReportStyle();
    }
    (block.reportStyle as Record<string, unknown>)[key] = value;
}

function ensureReportStyle(): NonNullable<CanvasBlock['reportStyle']> {
    const block = selectedBlock.value;
    if (!block) {
        return defaultReportStyle()!;
    }
    if (!block.reportStyle) {
        block.reportStyle = defaultReportStyle();
    }
    return block.reportStyle;
}

function seedDemo() {
    const s1 = crypto.randomUUID();
    const s2 = crypto.randomUUID();
    sitePages.value = [
        {
            id: s1,
            title: 'General',
            blocks: [
                { id: crypto.randomUUID(), type: 'text', label: 'Site name / ID', reportStyle: defaultReportStyle() },
                {
                    id: crypto.randomUUID(),
                    type: 'date',
                    label: 'Visit date',
                    reportStyle: defaultReportStyle(),
                },
            ],
        },
        {
            id: s2,
            title: 'Photos & access',
            blocks: [
                {
                    id: crypto.randomUUID(),
                    type: 'photo_set',
                    label: 'Approach / compound photos',
                    reportStyle: defaultReportStyle(),
                },
            ],
        },
    ];
    antennaPages.value = [
        {
            id: crypto.randomUUID(),
            title: 'Identification',
            blocks: [
                { id: crypto.randomUUID(), type: 'text', label: 'Sector label', reportStyle: defaultReportStyle() },
                { id: crypto.randomUUID(), type: 'photo', label: 'Hardware overview', reportStyle: defaultReportStyle() },
            ],
        },
    ];
    radioPages.value = [
        {
            id: crypto.randomUUID(),
            title: 'Checks',
            blocks: [
                { id: crypto.randomUUID(), type: 'boolean', label: 'Sweep OK', reportStyle: defaultReportStyle() },
                {
                    id: crypto.randomUUID(),
                    type: 'number',
                    label: 'RSS / power reading',
                    reportStyle: defaultReportStyle(),
                },
            ],
        },
    ];
    syncReportFromForm();
    selectedId.value = null;
}

function resetCanvas() {
    sitePages.value = [newPage()];
    antennaPages.value = [newPage()];
    radioPages.value = [newPage()];
    reportSite.value = [];
    reportAntenna.value = [];
    reportRadio.value = [];
    selectedId.value = null;
}

function setTab(tab: 'form' | 'report') {
    activeTab.value = tab;
    selectedId.value = null;
}

function reportBlockClass(block: CanvasBlock): string {
    const s = block.reportStyle ?? defaultReportStyle();
    const size =
        s?.textSize === 'sm' ? 'text-sm' : s?.textSize === 'lg' ? 'text-lg leading-snug' : 'text-base';
    const tone =
        s?.tone === 'muted'
            ? 'text-muted-foreground border-muted'
            : s?.tone === 'accent'
              ? 'border-primary bg-primary/5 border-l-4 pl-3'
              : 'border-border';
    const width = s?.width === 'half' ? 'md:inline-block md:w-[calc(50%-0.5rem)] md:align-top' : 'w-full';
    return cn('rounded-md border px-3 py-2', size, tone, width);
}
</script>

<template>
    <AppLayout>
    <Head title="Report builder prototype" />

    <div
        class="flex min-h-0 flex-1 flex-col gap-4 overflow-hidden rounded-xl p-4 pb-8"
        @click="clearSelection"
    >
        <div class="flex flex-shrink-0 flex-col gap-1">
            <h1 class="text-foreground text-xl font-semibold tracking-tight">
                Report builder (prototype)
            </h1>
            <p class="text-muted-foreground max-w-3xl text-sm">
                <strong class="text-foreground">Form</strong> defines fields, pagination (pages with optional titles for jump navigation), and scope. <strong class="text-foreground">Report layout</strong> orders and styles how those fields appear on web / PDF.
            </p>
        </div>

        <div class="flex flex-shrink-0 flex-wrap items-center gap-2">
            <div class="bg-muted inline-flex rounded-lg p-1" role="tablist" aria-label="Builder mode">
                <Button
                    variant="ghost"
                    size="sm"
                    class="rounded-md px-3"
                    :class="cn(activeTab === 'form' && 'bg-background shadow-sm dark:bg-background')"
                    @click.stop="setTab('form')"
                >
                    <ListOrdered class="mr-1 size-4" />
                    Form (input)
                </Button>
                <Button
                    variant="ghost"
                    size="sm"
                    class="rounded-md px-3"
                    :class="cn(activeTab === 'report' && 'bg-background shadow-sm dark:bg-background')"
                    @click.stop="setTab('report')"
                >
                    Report layout
                </Button>
            </div>
            <Separator orientation="vertical" class="mx-1 hidden h-8 md:inline-flex" />
            <Button variant="outline" size="sm" @click.stop="seedDemo"> Load demo </Button>
            <Button variant="ghost" size="sm" @click.stop="resetCanvas"> Clear all </Button>
            <Button v-if="activeTab === 'report'" variant="secondary" size="sm" @click.stop="syncReportFromForm">
                Sync fields from form
            </Button>
        </div>

        <!-- ========== FORM TAB ========== -->
        <div
            v-show="activeTab === 'form'"
            class="grid min-h-0 flex-1 gap-4 lg:grid-cols-[minmax(200px,240px)_1fr_minmax(220px,280px)]"
        >
            <Card class="flex min-h-[420px] flex-col overflow-hidden py-4">
                <CardHeader class="flex-shrink-0 pb-2">
                    <CardTitle class="text-base"> Field palette </CardTitle>
                    <CardDescription class="text-xs">
                        Drag into a page. Add pages per scope to paginate long inspections (titles power jump nav).
                    </CardDescription>
                </CardHeader>
                <CardContent class="min-h-0 flex-1 overflow-y-auto">
                    <draggable
                        :list="paletteItems"
                        :group="{ name: DND_FORM, pull: 'clone', put: false }"
                        :sort="false"
                        :clone="cloneField"
                        item-key="type"
                        class="flex flex-col gap-2"
                        ghost-class="opacity-40"
                    >
                        <template #item="{ element }">
                            <div
                                class="border-border bg-muted/40 hover:bg-muted/70 flex cursor-grab items-start gap-3 rounded-lg border px-3 py-2.5 active:cursor-grabbing"
                            >
                                <component :is="element.icon" class="text-muted-foreground mt-0.5 size-4 shrink-0" />
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-medium">{{ element.label }}</div>
                                    <div class="text-muted-foreground text-xs">{{ element.description }}</div>
                                </div>
                                <GripVertical class="text-muted-foreground mt-1 size-4 shrink-0 opacity-60" />
                            </div>
                        </template>
                    </draggable>
                </CardContent>
            </Card>

            <Card class="flex min-h-[420px] flex-col overflow-hidden py-4">
                <CardHeader class="flex-shrink-0 pb-2">
                    <CardTitle class="text-base"> Form canvas </CardTitle>
                    <CardDescription class="text-xs">
                        Site → Antenna → Radio. Each scope can have multiple pages with an optional title (mobile jump / step headers).
                    </CardDescription>
                </CardHeader>
                <CardContent class="custom-scrollbar min-h-0 flex-1 overflow-y-auto">
                    <div class="bg-muted/30 flex flex-col gap-6 rounded-xl border border-dashed p-4">
                        <!-- Site -->
                        <div>
                            <div class="text-muted-foreground mb-2 text-xs font-semibold uppercase tracking-wide">
                                Site
                            </div>
                            <div class="mb-3 flex flex-wrap gap-1.5">
                                <span class="text-muted-foreground mr-1 self-center text-[10px] uppercase">Jump</span>
                                <Button
                                    v-for="page in sitePages"
                                    :key="'jump-site-' + page.id"
                                    variant="outline"
                                    size="sm"
                                    class="h-7 rounded-full px-2.5 text-xs font-normal"
                                    @click.stop="scrollToPage(pageAnchor('site', page.id))"
                                >
                                    {{ pageJumpLabel(page) }}
                                </Button>
                            </div>
                            <div class="flex flex-col gap-4">
                                <div
                                    v-for="page in sitePages"
                                    :id="pageAnchor('site', page.id)"
                                    :key="page.id"
                                    class="bg-background scroll-mt-4 rounded-lg border p-3 shadow-sm"
                                    @click.stop
                                >
                                    <div class="mb-2 flex flex-wrap items-center gap-2">
                                        <Badge variant="secondary" class="text-[10px]"> Page </Badge>
                                        <Input
                                            v-model="page.title"
                                            class="h-8 max-w-xs text-sm"
                                            placeholder="Optional page title (jump nav & header)"
                                            @click.stop
                                        />
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="size-8 shrink-0"
                                            :disabled="sitePages.length <= 1"
                                            title="Remove page (blocks merge into previous)"
                                            @click.stop="removeSitePage(page.id)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </div>
                                    <draggable
                                        v-model="page.blocks"
                                        :group="{ name: DND_FORM, pull: true, put: true }"
                                        item-key="id"
                                        class="flex min-h-[64px] flex-col gap-2 rounded-md border border-dashed p-2"
                                        ghost-class="opacity-50"
                                    >
                                        <template #item="{ element }">
                                            <button
                                                type="button"
                                                class="flex w-full cursor-pointer items-center gap-2 rounded-md border px-2 py-2 text-left text-sm transition-colors"
                                                :class="
                                                    selectedId === element.id
                                                        ? 'border-primary bg-primary/5 ring-primary ring-1'
                                                        : 'border-transparent bg-muted/50 hover:bg-muted'
                                                "
                                                @click="selectBlock(element.id, $event)"
                                            >
                                                <GripVertical class="text-muted-foreground size-4 shrink-0" />
                                                <component
                                                    :is="iconForType(element.type)"
                                                    class="text-muted-foreground size-4 shrink-0"
                                                />
                                                <span class="truncate font-medium">{{ element.label }}</span>
                                            </button>
                                        </template>
                                    </draggable>
                                </div>
                            </div>
                            <Button variant="outline" size="sm" class="mt-2" @click.stop="addSitePage">
                                <Plus class="mr-1 size-4" />
                                Add site page
                            </Button>
                        </div>

                        <!-- Antenna -->
                        <div class="relative rounded-xl border-2 border-amber-500/35 bg-amber-500/5 p-4 dark:bg-amber-500/10">
                            <div class="mb-2 flex flex-wrap items-center gap-2">
                                <Antenna class="size-5 text-amber-700 dark:text-amber-400" />
                                <span class="text-sm font-semibold">Antenna</span>
                                <span class="rounded-full bg-amber-500/20 px-2 py-0.5 text-xs font-medium text-amber-900 dark:text-amber-200">
                                    Repeat · each antenna
                                </span>
                            </div>
                            <div class="mb-3 flex flex-wrap gap-1.5">
                                <span class="text-muted-foreground mr-1 self-center text-[10px] uppercase">Jump</span>
                                <Button
                                    v-for="page in antennaPages"
                                    :key="'jump-ant-' + page.id"
                                    variant="outline"
                                    size="sm"
                                    class="h-7 rounded-full px-2.5 text-xs font-normal"
                                    @click.stop="scrollToPage(pageAnchor('antenna', page.id))"
                                >
                                    {{ pageJumpLabel(page) }}
                                </Button>
                            </div>
                            <div class="flex flex-col gap-4">
                                <div
                                    v-for="page in antennaPages"
                                    :id="pageAnchor('antenna', page.id)"
                                    :key="page.id"
                                    class="bg-background scroll-mt-4 rounded-lg border border-amber-500/25 p-3 shadow-inner"
                                    @click.stop
                                >
                                    <div class="mb-2 flex flex-wrap items-center gap-2">
                                        <Badge variant="secondary" class="text-[10px]"> Page </Badge>
                                        <Input
                                            v-model="page.title"
                                            class="h-8 max-w-xs text-sm"
                                            placeholder="Optional page title"
                                            @click.stop
                                        />
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="size-8"
                                            :disabled="antennaPages.length <= 1"
                                            @click.stop="removeAntennaPage(page.id)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </div>
                                    <draggable
                                        v-model="page.blocks"
                                        :group="{ name: DND_FORM, pull: true, put: true }"
                                        item-key="id"
                                        class="flex min-h-[64px] flex-col gap-2 rounded-md border border-dashed p-2"
                                        ghost-class="opacity-50"
                                    >
                                        <template #item="{ element }">
                                            <button
                                                type="button"
                                                class="flex w-full cursor-pointer items-center gap-2 rounded-md border px-2 py-2 text-left text-sm transition-colors"
                                                :class="
                                                    selectedId === element.id
                                                        ? 'border-primary bg-primary/5 ring-primary ring-1'
                                                        : 'border-transparent bg-muted/50 hover:bg-muted'
                                                "
                                                @click="selectBlock(element.id, $event)"
                                            >
                                                <GripVertical class="text-muted-foreground size-4 shrink-0" />
                                                <component
                                                    :is="iconForType(element.type)"
                                                    class="text-muted-foreground size-4 shrink-0"
                                                />
                                                <span class="truncate font-medium">{{ element.label }}</span>
                                            </button>
                                        </template>
                                    </draggable>
                                </div>
                            </div>
                            <Button variant="outline" size="sm" class="mt-2" @click.stop="addAntennaPage">
                                <Plus class="mr-1 size-4" />
                                Add antenna page
                            </Button>

                            <!-- Radio nested -->
                            <div class="border-border mt-6 ml-2 border-l-2 pl-4">
                                <div class="mb-2 flex flex-wrap items-center gap-2">
                                    <RadioIcon class="text-primary size-5" />
                                    <span class="text-sm font-semibold">Radio</span>
                                    <span class="bg-primary/15 text-primary rounded-full px-2 py-0.5 text-xs font-medium">
                                        Repeat · each radio on antenna
                                    </span>
                                </div>
                                <div class="mb-3 flex flex-wrap gap-1.5">
                                    <span class="text-muted-foreground mr-1 self-center text-[10px] uppercase">Jump</span>
                                    <Button
                                        v-for="page in radioPages"
                                        :key="'jump-radio-' + page.id"
                                        variant="outline"
                                        size="sm"
                                        class="h-7 rounded-full px-2.5 text-xs font-normal"
                                        @click.stop="scrollToPage(pageAnchor('radio', page.id))"
                                    >
                                        {{ pageJumpLabel(page) }}
                                    </Button>
                                </div>
                                <div class="flex flex-col gap-4">
                                    <div
                                        v-for="page in radioPages"
                                        :id="pageAnchor('radio', page.id)"
                                        :key="page.id"
                                        class="bg-background scroll-mt-4 rounded-lg border p-3 shadow-sm"
                                        @click.stop
                                    >
                                        <div class="mb-2 flex flex-wrap items-center gap-2">
                                            <Badge variant="secondary" class="text-[10px]"> Page </Badge>
                                            <Input
                                                v-model="page.title"
                                                class="h-8 max-w-xs text-sm"
                                                placeholder="Optional page title"
                                                @click.stop
                                            />
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                class="size-8"
                                                :disabled="radioPages.length <= 1"
                                                @click.stop="removeRadioPage(page.id)"
                                            >
                                                <Trash2 class="size-4" />
                                            </Button>
                                        </div>
                                        <draggable
                                            v-model="page.blocks"
                                            :group="{ name: DND_FORM, pull: true, put: true }"
                                            item-key="id"
                                            class="flex min-h-[64px] flex-col gap-2 rounded-md border border-dashed p-2"
                                            ghost-class="opacity-50"
                                        >
                                            <template #item="{ element }">
                                                <button
                                                    type="button"
                                                    class="flex w-full cursor-pointer items-center gap-2 rounded-md border px-2 py-2 text-left text-sm transition-colors"
                                                    :class="
                                                        selectedId === element.id
                                                            ? 'border-primary bg-primary/5 ring-primary ring-1'
                                                            : 'border-transparent bg-muted/50 hover:bg-muted'
                                                    "
                                                    @click="selectBlock(element.id, $event)"
                                                >
                                                    <GripVertical class="text-muted-foreground size-4 shrink-0" />
                                                    <component
                                                        :is="iconForType(element.type)"
                                                        class="text-muted-foreground size-4 shrink-0"
                                                    />
                                                    <span class="truncate font-medium">{{ element.label }}</span>
                                                </button>
                                            </template>
                                        </draggable>
                                    </div>
                                </div>
                                <Button variant="outline" size="sm" class="mt-2" @click.stop="addRadioPage">
                                    <Plus class="mr-1 size-4" />
                                    Add radio page
                                </Button>
                            </div>
                        </div>

                        <p class="text-muted-foreground flex items-start gap-2 text-xs">
                            <ChevronRight class="mt-0.5 size-4 shrink-0" />
                            Extra pages shorten each screen on mobile; titles appear as jump chips and can become step titles in the app.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <!-- Inspector form -->
            <Card class="flex min-h-[420px] flex-col overflow-hidden py-4">
                <CardHeader class="flex-shrink-0 pb-2">
                    <CardTitle class="text-base"> Inspector </CardTitle>
                    <CardDescription class="text-xs"> Field definition (shared with report after sync). </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <template v-if="selectedBlock">
                        <div class="space-y-2">
                            <Label for="ctx">Context</Label>
                            <Input id="ctx" :model-value="inspectorContext ?? ''" readonly class="bg-muted text-xs" />
                        </div>
                        <div class="space-y-2">
                            <Label for="label">Label</Label>
                            <Input
                                id="label"
                                :model-value="selectedBlock.label"
                                @update:model-value="updateSelectedLabel"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="ftype">Field type</Label>
                            <Input id="ftype" :model-value="selectedBlock.type" readonly class="bg-muted font-mono text-xs" />
                        </div>
                    </template>
                    <p v-else class="text-muted-foreground text-sm">Select a field on the form canvas.</p>
                </CardContent>
            </Card>
        </div>

        <!-- ========== REPORT TAB ========== -->
        <div
            v-show="activeTab === 'report'"
            class="grid min-h-0 flex-1 gap-4 lg:grid-cols-[1fr_minmax(220px,280px)]"
        >
            <Card class="flex min-h-[420px] flex-col overflow-hidden py-4">
                <CardHeader class="flex-shrink-0 pb-2">
                    <CardTitle class="text-base"> Report preview </CardTitle>
                    <CardDescription class="text-xs">
                        Drag to reorder. Half-width pairs sit side-by-side on wide PDF/web. Use Sync when you add fields on the Form tab.
                    </CardDescription>
                </CardHeader>
                <CardContent class="custom-scrollbar min-h-0 flex-1 overflow-y-auto">
                    <div v-if="reportSite.length === 0 && reportAntenna.length === 0 && reportRadio.length === 0" class="text-muted-foreground py-12 text-center text-sm">
                        No fields yet. Go to Form (input) and add fields, then click “Sync fields from form”.
                    </div>
                    <div v-else class="bg-muted/30 flex flex-col gap-6 rounded-xl border border-dashed p-4">
                        <div v-if="reportSite.length">
                            <div class="text-muted-foreground mb-2 text-xs font-semibold uppercase">Site</div>
                            <div class="flex flex-wrap gap-2">
                                <draggable
                                    v-model="reportSite"
                                    :group="{ name: DND_REPORT, pull: true, put: true }"
                                    item-key="id"
                                    class="flex w-full flex-wrap gap-2"
                                    ghost-class="opacity-50"
                                    @click.stop
                                >
                                    <template #item="{ element }">
                                        <button
                                            type="button"
                                            :class="reportBlockClass(element)"
                                            class="text-left"
                                            @click="selectBlock(element.id, $event)"
                                        >
                                            <div class="text-muted-foreground text-[10px] uppercase">Field</div>
                                            <div class="font-medium">{{ element.label }}</div>
                                        </button>
                                    </template>
                                </draggable>
                            </div>
                        </div>
                        <div v-if="reportAntenna.length" class="rounded-xl border-2 border-amber-500/35 p-3">
                            <div class="mb-2 text-sm font-semibold text-amber-800 dark:text-amber-200">Antenna (each)</div>
                            <div class="flex flex-wrap gap-2">
                                <draggable
                                    v-model="reportAntenna"
                                    :group="{ name: DND_REPORT, pull: true, put: true }"
                                    item-key="id"
                                    class="flex w-full flex-wrap gap-2"
                                    ghost-class="opacity-50"
                                >
                                    <template #item="{ element }">
                                        <button
                                            type="button"
                                            :class="reportBlockClass(element)"
                                            class="text-left"
                                            @click="selectBlock(element.id, $event)"
                                        >
                                            <div class="text-muted-foreground text-[10px] uppercase">Field</div>
                                            <div class="font-medium">{{ element.label }}</div>
                                        </button>
                                    </template>
                                </draggable>
                            </div>
                        </div>
                        <div v-if="reportRadio.length" class="border-primary/30 rounded-xl border-2 p-3">
                            <div class="text-primary mb-2 text-sm font-semibold">Radio (each)</div>
                            <div class="flex flex-wrap gap-2">
                                <draggable
                                    v-model="reportRadio"
                                    :group="{ name: DND_REPORT, pull: true, put: true }"
                                    item-key="id"
                                    class="flex w-full flex-wrap gap-2"
                                    ghost-class="opacity-50"
                                >
                                    <template #item="{ element }">
                                        <button
                                            type="button"
                                            :class="reportBlockClass(element)"
                                            class="text-left"
                                            @click="selectBlock(element.id, $event)"
                                        >
                                            <div class="text-muted-foreground text-[10px] uppercase">Field</div>
                                            <div class="font-medium">{{ element.label }}</div>
                                        </button>
                                    </template>
                                </draggable>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card class="flex min-h-[420px] flex-col overflow-hidden py-4">
                <CardHeader class="flex-shrink-0 pb-2">
                    <CardTitle class="text-base"> Report inspector </CardTitle>
                    <CardDescription class="text-xs">Presentation only — same field, different layout.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <template v-if="selectedBlock">
                        <div class="space-y-2">
                            <Label>Field</Label>
                            <Input :model-value="selectedBlock.label" readonly class="bg-muted" />
                        </div>
                        <div class="space-y-2">
                            <Label for="textSize">Text size</Label>
                            <select
                                id="textSize"
                                class="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:outline-none"
                                :value="ensureReportStyle().textSize"
                                @change="
                                    applyReportStyle(
                                        'textSize',
                                        ($event.target as HTMLSelectElement).value as 'sm' | 'base' | 'lg',
                                    )
                                "
                            >
                                <option value="sm">Small</option>
                                <option value="base">Body</option>
                                <option value="lg">Large</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="width">Width</Label>
                            <select
                                id="width"
                                class="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:outline-none"
                                :value="ensureReportStyle().width"
                                @change="
                                    applyReportStyle(
                                        'width',
                                        ($event.target as HTMLSelectElement).value as 'full' | 'half',
                                    )
                                "
                            >
                                <option value="full">Full row</option>
                                <option value="half">Half (pair side-by-side)</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="tone">Tone / emphasis</Label>
                            <select
                                id="tone"
                                class="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:outline-none"
                                :value="ensureReportStyle().tone"
                                @change="
                                    applyReportStyle(
                                        'tone',
                                        ($event.target as HTMLSelectElement).value as ReportTone,
                                    )
                                "
                            >
                                <option value="default">Default</option>
                                <option value="muted">Muted</option>
                                <option value="accent">Accent bar</option>
                            </select>
                        </div>
                    </template>
                    <p v-else class="text-muted-foreground text-sm">Select a block in the preview to style it.</p>
                </CardContent>
            </Card>
        </div>
    </div>
    </AppLayout>
</template>
