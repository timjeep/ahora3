<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Copy, EyeOff, GripVertical, Save, SkipBack, Trash2, Undo2, Upload } from 'lucide-vue-next';
import draggable from 'vuedraggable';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import DeleteModal from '@/components/DeleteModal.vue';
import FormPageWalker from '@/components/FormPageWalker.vue';
import FormPagesEditor from '@/components/FormPagesEditor.vue';
import ReportHiddenFields from '@/components/ReportHiddenFields.vue';
import ReportOutlineEditor from '@/components/ReportOutlineEditor.vue';
import { supportsPlaceholder } from '@/lib/fieldHints';
import { isPhotosField, photoLimits, photoOrientation } from '@/lib/photos';
import { fieldWidth, fitRow, groupLegacyRows } from '@/lib/reportRows';
import { PHOTO_RATIOS } from '@/lib/reportStyle';
import { dragScrollOptions } from '@/lib/dragScroll';
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import Toggle from '@/components/ui/checkbox/Toggle.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    form: { type: Object, required: true },
    kinds: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: true },
    task: { type: Object, default: null },
    formats: { type: Array, default: () => [] },
    taskTypes: { type: Object, default: () => ({}) },
    versions: { type: Array, default: () => [] },
    publishedBlockIds: { type: Array, default: () => [] },
    answeredBlockIds: { type: Array, default: () => [] },
});

const page = usePage();
const activeTab = ref('form');
const selectedId = ref(null);
const draggingBuilderItem = ref(false);
const name = ref(initialTaskName());
const preview = ref({});
const previewComments = reactive({});

const palette = [
    { type: 'text', label: 'Short text' },
    { type: 'longtext', label: 'Long text' },
    { type: 'number', label: 'Number' },
    { type: 'boolean', label: 'Checkbox' },
    { type: 'select', label: 'Select' },
    { type: 'decision', label: 'Decision' },
    { type: 'date', label: 'Date' },
    { type: 'time', label: 'Time' },
    { type: 'datetime', label: 'Date and time' },
    { type: 'phone', label: 'Telephone' },
    { type: 'email', label: 'Email' },
    { type: 'range', label: 'Range' },
    { type: 'photos', label: 'Photos' },
    { type: 'static', label: 'Label / note' },
    { type: 'table', label: 'Table' },
    { type: 'distance', label: 'Distance' },
    { type: 'ohms', label: 'Ohms' },
    { type: 'issues', label: 'Issue list' },
    { type: 'grounding', label: 'Grounding layout' },
    { type: 'electrical', label: 'Electrical plan' },
    { type: 'pipe', label: 'Pipe' },
    { type: 'deload', label: 'Deload table' },
    { type: 'battery', label: 'Battery test' },
    { type: 'bom', label: 'Bill of materials' },
];

const taskType = ref(props.task?.task_type ?? '');
const reportFormatId = ref(props.task?.report_format_id ?? '');
const isNewTask = computed(() => Boolean(props.task) && !props.task.id);
const identityReady = computed(() => !props.task || (name.value.trim() !== '' && taskType.value !== ''));
const showBuilder = computed(() => !isNewTask.value && identityReady.value);

function initialTaskName() {
    const value = props.task ? (props.task.name ?? '') : (props.form?.name ?? '');

    return props.task && value.trim() === 'Untitled task' ? '' : value;
}

function style() {
    return { textSize: 'base', width: 100, tone: 'default', label: 'top', align: 'left', photoLayout: 'flow', photoColumns: 1, photoRatio: '1:1', flow: null, row: null };
}

function hydrateBlock(block, placed) {
    const config = { ...(block.config ?? {}) };
    let type = block.type;
    if (isPhotosField(type)) {
        const limits = photoLimits(config);
        config.min = limits.min;
        config.max = limits.max;
        config.required = limits.min > 0;
        config.orientation = photoOrientation(config);
        config.frontPage = Boolean(config.frontPage);
        delete config.multiple;
        type = 'photos';
    } else if (type === 'static') {
        config.required = false;
    } else {
        config.required = Boolean(config.required);
    }

    if (type === 'decision') {
        config.options = (config.options ?? []).map((option) => ({
            value: option.value,
            label: option.label ?? '',
            pages: (option.pages ?? []).map((item) => ({
                id: item.id,
                title: item.title ?? '',
                blocks: (item.blocks ?? []).map((child) => hydrateBlock(child, placed)),
            })),
        }));
    }

    return {
        id: block.id,
        type,
        label: block.label,
        config,
        reportStyle: { ...style(), ...(block.reportStyle ?? {}), ...(placed?.styles?.[block.id] ?? {}) },
    };
}

function indexBlocks(pages, byId) {
    pages.forEach((item) => {
        item.blocks.forEach((block) => {
            byId[block.id] = block;
            if (block.type === 'decision') {
                (block.config.options ?? []).forEach((option) => indexBlocks(option.pages ?? [], byId));
            }
        });
    });
}

function orderedBlocks(pages) {
    const blocks = [];
    pages.forEach((item) => {
        item.blocks.forEach((block) => {
            blocks.push(block);
            if (block.type === 'decision') {
                (block.config.options ?? []).forEach((option) => {
                    blocks.push(...orderedBlocks(option.pages ?? []));
                });
            }
        });
    });

    return blocks;
}

function treeIds(block) {
    const ids = [block.id];
    if (block.type !== 'decision') {
        return ids;
    }
    for (const option of block.config?.options ?? []) {
        for (const page of option.pages ?? []) {
            for (const child of page.blocks ?? []) {
                ids.push(...treeIds(child));
            }
        }
    }

    return ids;
}

function hydrate(definition) {
    return (definition?.sections ?? []).map((section) => {
        const pages = (section.pages ?? []).map((item) => ({
            id: item.id,
            title: item.title ?? '',
            blocks: (item.blocks ?? []).map((block) => hydrateBlock(block, null)),
        }));
        const placed = props.task?.placement?.sections?.find((item) => item.id === section.id);
        const byId = {};
        indexBlocks(pages, byId);
        pages.forEach((item) => {
            item.blocks = item.blocks.map((block) => hydrateBlock(block, placed));
        });
        indexBlocks(pages, byId);
        const hiddenIds = (Array.isArray(placed?.hidden) ? placed.hidden : []).filter((id) => typeof id === 'string' && byId[id]);
        const hidden = new Set(hiddenIds);
        const visibleById = Object.fromEntries(Object.entries(byId).filter(([id]) => !hidden.has(id)));
        const order = placed?.order?.length ? [...placed.order] : (section.reportOrder?.length ? [...section.reportOrder] : Object.keys(byId));
        Object.keys(byId).forEach((id) => {
            if (!order.includes(id) && !hidden.has(id)) {
                order.push(id);
            }
        });

        return {
            id: section.id,
            kind: section.kind,
            pages,
            outline: outlineFor(order.filter((id) => !hidden.has(id)), visibleById, placed, displayKind(section.kind)),
            hidden: hiddenIds.map((id) => byId[id]),
        };
    });
}

const sections = ref(hydrate(props.form.definition));

function setPhotoMinimum(event) {
    const min = Math.max(0, Math.trunc(Number(event.target.value)));
    selected.value.config.min = Number.isFinite(min) ? min : 1;
    if (selected.value.config.max < selected.value.config.min) {
        selected.value.config.max = selected.value.config.min;
    }
    selected.value.config.required = selected.value.config.min > 0;
}

function setRequired(required) {
    if (!selected.value) {
        return;
    }

    selected.value.config.required = required;

    if (!isPhotosField(selected.value.type)) {
        return;
    }

    if (required) {
        if (selected.value.config.min < 1) {
            selected.value.config.min = 1;
        }

        return;
    }

    selected.value.config.min = 0;
}

function selectedSection() {
    return sections.value.find((section) => findBlock(section.pages, selectedId.value)) ?? null;
}

const photoFlows = computed(() => {
    const section = selectedSection();
    if (!section) {
        return [];
    }
    const groups = new Map();
    reportFields(section).forEach((block) => {
        const flow = block.reportStyle?.flow;
        if (!flow || !isPhotosField(block.type)) {
            return;
        }
        const labels = groups.get(flow) ?? [];
        labels.push(block.label);
        groups.set(flow, labels);
    });

    return [...groups.entries()].map(([id, labels]) => ({ id, label: labels.join(', ') }));
});

function gatherFlow(section, flowId) {
    let target = null;
    let owner = null;
    let insertAt = 0;
    const members = [];
    eachNode(section, (node) => {
        node.rows.forEach((row) => {
            row.blocks.forEach((block, index) => {
                if (block.reportStyle?.flow !== flowId) {
                    return;
                }
                if (!target) {
                    target = row;
                    owner = node;
                    insertAt = index;
                }
                members.push(block);
            });
        });
    });
    if (!target || !owner || members.length < 2) {
        return;
    }
    eachNode(section, (node) => {
        node.rows.forEach((row) => {
            row.blocks = row.blocks.filter((block) => block.reportStyle?.flow !== flowId);
        });
        node.rows = node.rows.filter((row) => row.blocks.length > 0);
    });
    members.forEach((block) => {
        block.reportStyle.row = target.id;
    });
    target.blocks.splice(Math.min(insertAt, target.blocks.length), 0, ...members);
    if (!owner.rows.includes(target)) {
        owner.rows.push(target);
    }
    fitRow(target.blocks);
}

function setPhotoFlow(event) {
    const block = selected.value;
    const section = selectedSection();
    if (!block || !section) {
        return;
    }
    const value = event.target.value;
    if (value === '') {
        block.reportStyle.flow = null;

        return;
    }
    if (value === 'new') {
        block.reportStyle.flow = crypto.randomUUID();

        return;
    }
    const lead = reportFields(section).find((item) => item.id !== block.id && item.reportStyle?.flow === value);
    block.reportStyle.flow = value;
    if (lead) {
        block.reportStyle.photoColumns = lead.reportStyle.photoColumns;
        block.reportStyle.photoRatio = lead.reportStyle.photoRatio || '1:1';
        block.reportStyle.photoLayout = lead.reportStyle.photoLayout;
    }
    gatherFlow(section, value);
}

function sharePhotoSetting(key) {
    const block = selected.value;
    const flow = block?.reportStyle?.flow;
    const section = selectedSection();
    if (!block || !flow || !section) {
        return;
    }
    reportFields(section).forEach((item) => {
        if (item.reportStyle?.flow === flow) {
            item.reportStyle[key] = block.reportStyle[key];
        }
    });
}

function setPhotoMaximum(event) {
    const max = Math.max(1, Math.trunc(Number(event.target.value)));
    selected.value.config.max = Number.isFinite(max) ? max : 1;
    if (selected.value.config.min > selected.value.config.max) {
        selected.value.config.min = selected.value.config.max;
    }
    selected.value.config.required = selected.value.config.min > 0;
}

function cloneField(item) {
    const block = {
        id: crypto.randomUUID(),
        type: item.type,
        label: item.label,
        config: {},
        reportStyle: style(),
    };
    if (item.type === 'select') {
        block.config = { style: 'select', multiple: false, options: ['Yes', 'No'] };
    }
    if (item.type === 'decision') {
        block.config = {
            options: [
                { value: crypto.randomUUID(), label: 'Yes', pages: [{ id: crypto.randomUUID(), title: '', blocks: [] }] },
                { value: crypto.randomUUID(), label: 'No', pages: [{ id: crypto.randomUUID(), title: '', blocks: [] }] },
            ],
        };
    }
    if (item.type === 'table') {
        block.config = { columns: ['Column 1', 'Column 2'] };
    }
    if (item.type === 'distance') {
        block.config = { scale: 'short' };
    }
    if (item.type === 'photos') {
        block.config.min = 1;
        block.config.max = 1;
        block.config.orientation = 'landscape';
        block.config.frontPage = false;
    }
    block.config.required = item.type !== 'static';

    return block;
}

function rowsFor(order, byId, placed) {
    const stored = placed?.rows;
    if (Array.isArray(stored) && stored.length > 0) {
        const rows = [];
        const seen = new Set();
        stored.forEach((row) => {
            const rowId = row.id || crypto.randomUUID();
            const blocks = (row.fields ?? []).map((id) => byId[id]).filter(Boolean);
            blocks.forEach((block) => {
                seen.add(block.id);
                block.reportStyle.width = fieldWidth(block.reportStyle.width);
                block.reportStyle.row = rowId;
            });
            if (blocks.length > 0) {
                rows.push({ id: rowId, blocks });
            }
        });
        order.forEach((id) => {
            if (byId[id] && !seen.has(id)) {
                const rowId = crypto.randomUUID();
                byId[id].reportStyle.width = fieldWidth(byId[id].reportStyle.width);
                byId[id].reportStyle.row = rowId;
                rows.push({ id: rowId, blocks: [byId[id]] });
            }
        });

        return rows;
    }

    const blocks = order.map((id) => byId[id]).filter(Boolean);
    const grouped = rowsFromBlockIds(blocks);
    if (grouped) {
        return grouped;
    }

    return groupLegacyRows(blocks);
}

function rowsFromBlockIds(blocks) {
    if (!blocks.some((block) => block.reportStyle?.row)) {
        return null;
    }
    const rows = [];
    const index = new Map();
    blocks.forEach((block) => {
        const rowId = block.reportStyle?.row || crypto.randomUUID();
        if (!index.has(rowId)) {
            index.set(rowId, rows.length);
            rows.push({ id: rowId, blocks: [] });
        }
        block.reportStyle.width = fieldWidth(block.reportStyle.width);
        rows[index.get(rowId)].blocks.push(block);
    });

    return rows;
}

function displayKind(kind) {
    const name = String(kind ?? '').trim();

    if (name === '') {
        return 'Section';
    }

    return name.charAt(0).toUpperCase() + name.slice(1);
}

function includedInContents(value) {
    if (value === undefined || value === null) {
        return true;
    }

    return value !== false && value !== 'false' && value !== 0 && value !== '0';
}

function blankReportSection(title) {
    return {
        id: crypto.randomUUID(),
        title,
        toc: true,
        rows: [],
        sections: [],
    };
}

function takeStoredRows(storedRows, byId, seen) {
    const rows = [];
    (storedRows ?? []).forEach((row) => {
        const rowId = row?.id || crypto.randomUUID();
        const blocks = (row?.fields ?? []).map((id) => byId[id]).filter((block) => block && !seen.has(block.id));
        blocks.forEach((block) => {
            seen.add(block.id);
            block.reportStyle.width = fieldWidth(block.reportStyle.width);
            block.reportStyle.row = rowId;
        });
        if (blocks.length > 0) {
            rows.push({ id: rowId, blocks });
        }
    });

    return rows;
}

function outlineFor(order, byId, placed, title) {
    const stored = placed?.groups;

    if (!Array.isArray(stored) || stored.length === 0) {
        return [{
            id: crypto.randomUUID(),
            title,
            toc: true,
            rows: rowsFor(order, byId, placed),
            sections: [],
        }];
    }

    const seen = new Set();

    function readNode(node, fallback) {
        return {
            id: node.id || crypto.randomUUID(),
            title: typeof node.title === 'string' ? node.title : fallback,
            toc: includedInContents(node.toc),
            rows: takeStoredRows(node.rows, byId, seen),
            sections: (Array.isArray(node.sections) ? node.sections : [])
                .filter((child) => child && typeof child === 'object')
                .map((child) => readNode(child, 'Subsection')),
        };
    }

    const outline = stored.filter((node) => node && typeof node === 'object').map((node) => readNode(node, title));

    if (outline.length === 0) {
        return [{
            id: crypto.randomUUID(),
            title,
            toc: true,
            rows: rowsFor(order, byId, placed),
            sections: [],
        }];
    }

    order.forEach((id) => {
        if (!byId[id] || seen.has(id)) {
            return;
        }
        const rowId = crypto.randomUUID();
        byId[id].reportStyle.width = fieldWidth(byId[id].reportStyle.width);
        byId[id].reportStyle.row = rowId;
        outline[0].rows.push({ id: rowId, blocks: [byId[id]] });
        seen.add(id);
    });

    return outline;
}

function ensureOutline(section) {
    if (!Array.isArray(section.outline) || section.outline.length === 0) {
        section.outline = [blankReportSection(displayKind(section.kind))];
    }
    const prepare = (node) => {
        if (!Array.isArray(node.rows)) {
            node.rows = [];
        }
        if (!Array.isArray(node.sections)) {
            node.sections = [];
        }
        node.sections.forEach(prepare);
    };
    section.outline.forEach(prepare);
}

function eachNode(section, visit) {
    ensureOutline(section);
    const walk = (nodes) => {
        nodes.forEach((node) => {
            visit(node);
            walk(node.sections ?? []);
        });
    };
    walk(section.outline);
}

function reportFields(section) {
    const blocks = [];
    eachNode(section, (node) => {
        node.rows.forEach((row) => blocks.push(...row.blocks));
    });

    return blocks;
}

function assignRowIds(section) {
    eachNode(section, (node) => {
        node.rows.forEach((row) => {
            row.blocks.forEach((block) => {
                block.reportStyle.row = row.id;
            });
        });
    });
}

function hiddenFields(section) {
    if (!Array.isArray(section.hidden)) {
        section.hidden = [];
    }

    return section.hidden;
}

function syncReportBlocks(section) {
    const onForm = orderedBlocks(section.pages);
    const byId = new Map(onForm.map((block) => [block.id, block]));
    eachNode(section, (node) => {
        node.rows.forEach((row) => {
            row.blocks = row.blocks.filter((block) => byId.has(block.id));
        });
        node.rows = node.rows.filter((row) => row.blocks.length > 0);
    });
    section.hidden = hiddenFields(section).filter((block) => byId.has(block.id));
    const listed = new Set([
        ...reportFields(section).map((block) => block.id),
        ...section.hidden.map((block) => block.id),
    ]);
    for (const block of onForm) {
        if (!listed.has(block.id)) {
            const rowId = crypto.randomUUID();
            block.reportStyle.width = fieldWidth(block.reportStyle.width);
            block.reportStyle.row = rowId;
            section.outline[0].rows.push({ id: rowId, blocks: [block] });
        }
    }
}

function onAdd(section, block) {
    if (!block?.id || reportFields(section).some((item) => item.id === block.id) || hiddenFields(section).some((item) => item.id === block.id)) {
        return;
    }
    const rowId = crypto.randomUUID();
    block.reportStyle.width = fieldWidth(block.reportStyle?.width);
    block.reportStyle.row = rowId;
    ensureOutline(section);
    section.outline[0].rows.push({ id: rowId, blocks: [block] });
}

watch(activeTab, (tab) => {
    if (tab === 'report') {
        sections.value.forEach(syncReportBlocks);
    }
});

function findBlock(pages, id) {
    for (const item of pages) {
        for (const block of item.blocks) {
            if (block.id === id) {
                return block;
            }
            if (block.type === 'decision') {
                for (const option of block.config?.options ?? []) {
                    const found = findBlock(option.pages ?? [], id);
                    if (found) {
                        return found;
                    }
                }
            }
        }
    }

    return null;
}

const selected = computed(() => {
    for (const section of sections.value) {
        const block = findBlock(section.pages, selectedId.value);
        if (block) {
            return block;
        }
    }

    return null;
});

const pagePendingDelete = ref(null);
const sectionPendingDelete = ref(null);
const addableKinds = computed(() => props.kinds.filter((kind) => kind !== 'site'));

function canRemoveSection(section) {
    return props.canEdit && section.kind !== 'site';
}

const undoStack = ref([]);
const openVersionId = ref(null);

function cloneSections() {
    return JSON.parse(JSON.stringify(sections.value));
}

function rememberUndo() {
    undoStack.value.push({
        sections: cloneSections(),
        selectedId: selectedId.value,
    });
    if (undoStack.value.length > 40) {
        undoStack.value.shift();
    }
}

function undoLast() {
    const snapshot = undoStack.value.pop();
    if (!snapshot || !props.canEdit) {
        return;
    }
    sections.value = snapshot.sections;
    selectedId.value = snapshot.selectedId;
}

function undoShortcut(event) {
    if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'z' || event.shiftKey) {
        return;
    }
    const target = event.target;
    if (target instanceof HTMLElement && (target.closest('input, textarea, select, [contenteditable="true"]'))) {
        return;
    }
    if (undoStack.value.length === 0) {
        return;
    }
    event.preventDefault();
    undoLast();
}

function currentBlockIds() {
    const ids = new Set();
    sections.value.forEach((section) => {
        orderedBlocks(section.pages).forEach((block) => ids.add(block.id));
    });

    return ids;
}

function missingFieldsFrom(definition) {
    const present = currentBlockIds();
    const missing = [];

    const walk = (pages, sectionKind, parent) => {
        (pages ?? []).forEach((page) => {
            (page.blocks ?? []).forEach((block) => {
                if (!present.has(block.id)) {
                    missing.push({
                        id: block.id,
                        label: block.label,
                        type: block.type,
                        sectionKind,
                        pageTitle: page.title ?? '',
                        parent,
                        block,
                    });

                    return;
                }
                if (block.type === 'decision') {
                    (block.config?.options ?? []).forEach((option) => {
                        walk(option.pages ?? [], sectionKind, {
                            decisionId: block.id,
                            optionValue: option.value,
                            optionLabel: option.label ?? '',
                        });
                    });
                }
            });
        });
    };

    (definition?.sections ?? []).forEach((section) => {
        walk(section.pages ?? [], section.kind, null);
    });

    return missing;
}

function versionMissingFields(version) {
    return missingFieldsFrom(version.definition);
}

function formatVersionDate(value) {
    if (!value) {
        return 'Previous version';
    }
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? 'Previous version' : date.toLocaleString();
}

function findPageForBlock(pages, id) {
    for (const page of pages ?? []) {
        if ((page.blocks ?? []).some((block) => block.id === id)) {
            return page;
        }
        for (const block of page.blocks ?? []) {
            if (block.type !== 'decision') {
                continue;
            }
            for (const option of block.config?.options ?? []) {
                const found = findPageForBlock(option.pages ?? [], id);
                if (found) {
                    return found;
                }
            }
        }
    }

    return null;
}

function findDecisionOption(pages, decisionId, optionValue) {
    for (const page of pages ?? []) {
        for (const block of page.blocks ?? []) {
            if (block.id === decisionId && block.type === 'decision') {
                return (block.config?.options ?? []).find((option) => option.value === optionValue) ?? null;
            }
            if (block.type === 'decision') {
                for (const option of block.config?.options ?? []) {
                    const found = findDecisionOption(option.pages ?? [], decisionId, optionValue);
                    if (found) {
                        return found;
                    }
                }
            }
        }
    }

    return null;
}

function restoreTarget(item) {
    const section = sections.value.find((entry) => entry.kind === item.sectionKind) ?? sections.value[0];
    if (!section) {
        return null;
    }

    if (item.parent) {
        const option = findDecisionOption(section.pages, item.parent.decisionId, item.parent.optionValue);
        if (option) {
            if (!Array.isArray(option.pages) || option.pages.length === 0) {
                option.pages = [{ id: crypto.randomUUID(), title: '', blocks: [] }];
            }

            return { section, blocks: option.pages[0].blocks };
        }
    }

    if (selectedId.value) {
        const page = findPageForBlock(section.pages, selectedId.value);
        if (page) {
            return { section, blocks: page.blocks };
        }
    }

    if (!Array.isArray(section.pages) || section.pages.length === 0) {
        section.pages = [{ id: crypto.randomUUID(), title: '', blocks: [] }];
    }

    return { section, blocks: section.pages[0].blocks };
}

function clearFrontPageExcept(keepId) {
    sections.value.forEach((section) => {
        orderedBlocks(section.pages).forEach((block) => {
            if (isPhotosField(block.type) && block.id !== keepId) {
                block.config.frontPage = false;
            }
        });
    });
}

function setFrontPagePhoto(enabled) {
    if (!selected.value || !isPhotosField(selected.value.type) || !props.canEdit) {
        return;
    }
    selected.value.config.frontPage = Boolean(enabled);
    if (selected.value.config.frontPage) {
        clearFrontPageExcept(selected.value.id);
    }
}

function restoreField(item) {
    if (!props.canEdit || currentBlockIds().has(item.id)) {
        return;
    }
    const target = restoreTarget(item);
    if (!target) {
        return;
    }
    rememberUndo();
    const block = hydrateBlock(JSON.parse(JSON.stringify(item.block)), null);
    if (isPhotosField(block.type) && block.config.frontPage) {
        const already = sections.value.some((section) => orderedBlocks(section.pages).some((existing) => isPhotosField(existing.type) && existing.config?.frontPage));
        if (already) {
            block.config.frontPage = false;
        }
    }
    target.blocks.push(block);
    onAdd(target.section, block);
    selectedId.value = block.id;
}

function forgetIds(ids) {
    sections.value.forEach((section) => {
        eachNode(section, (node) => {
            node.rows.forEach((row) => {
                row.blocks = row.blocks.filter((block) => !ids.includes(block.id));
            });
            node.rows = node.rows.filter((row) => row.blocks.length > 0);
        });
    });
    if (ids.includes(selectedId.value)) {
        selectedId.value = null;
    }
}

const fieldPendingDelete = ref(null);

function fieldWasPublished(ids) {
    return ids.some((id) => props.publishedBlockIds.includes(id));
}

function fieldHasAnswers(ids) {
    return ids.some((id) => props.answeredBlockIds.includes(id));
}

function removeFieldNow(pending) {
    rememberUndo();
    const index = pending.blocks.findIndex((item) => item.id === pending.block.id);
    if (index >= 0) {
        pending.blocks.splice(index, 1);
    }
    forgetIds(pending.ids);
}

function askRemoveField(payload) {
    if (!props.canEdit || !payload?.block) {
        return;
    }
    const ids = treeIds(payload.block);
    const pending = {
        blocks: payload.blocks,
        block: payload.block,
        ids,
        name: payload.block.label || 'Untitled field',
        hasAnswers: fieldHasAnswers(ids),
        nested: ids.length > 1,
    };
    if (!fieldWasPublished(ids)) {
        removeFieldNow(pending);

        return;
    }
    fieldPendingDelete.value = pending;
}

function confirmRemoveField() {
    const pending = fieldPendingDelete.value;
    fieldPendingDelete.value = null;
    if (!pending) {
        return;
    }
    removeFieldNow(pending);
}

const fieldRemoveConfirm = computed(() => {
    const pending = fieldPendingDelete.value;
    if (!pending) {
        return '';
    }
    const parts = [`Remove "${pending.name}"? This field was on a published form.`];
    if (pending.nested) {
        parts.push('Fields under its choices are removed as well.');
    }
    if (pending.hasAnswers) {
        parts.push(pending.nested
            ? 'Jobs have saved answers for this field or fields under it.'
            : 'Jobs have saved answers for this field.');
    }

    return parts.join(' ');
});

function askRemovePage(payload) {
    if (!props.canEdit || (payload.keepOne && payload.pages.length <= 1)) {
        return;
    }
    pagePendingDelete.value = {
        pages: payload.pages,
        pageId: payload.page.id,
        name: payload.page.title || 'Untitled page',
        keepOne: payload.keepOne,
    };
}

function confirmRemovePage() {
    const pending = pagePendingDelete.value;
    pagePendingDelete.value = null;
    if (!pending) {
        return;
    }
    const index = pending.pages.findIndex((item) => item.id === pending.pageId);
    if (index < 0 || (pending.keepOne && pending.pages.length <= 1)) {
        return;
    }
    rememberUndo();
    const removed = pending.pages[index];
    if (pending.pages.length > 1) {
        const target = pending.pages[index === 0 ? 1 : index - 1];
        target.blocks.push(...removed.blocks);
    } else {
        forgetIds(removed.blocks.flatMap((block) => treeIds(block)));
    }
    pending.pages.splice(index, 1);
}

function askRemoveSection(section) {
    if (!canRemoveSection(section)) {
        return;
    }
    sectionPendingDelete.value = {
        id: section.id,
        name: section.kind,
    };
}

function confirmRemoveSection() {
    const pending = sectionPendingDelete.value;
    sectionPendingDelete.value = null;
    if (!pending) {
        return;
    }
    const index = sections.value.findIndex((item) => item.id === pending.id);
    if (index < 0 || sections.value[index].kind === 'site') {
        return;
    }
    rememberUndo();
    const removedIds = sections.value[index].pages.flatMap((item) => item.blocks.flatMap((block) => treeIds(block)));
    if (removedIds.includes(selectedId.value)) {
        selectedId.value = null;
    }
    sections.value.splice(index, 1);
}

function addSection(kind) {
    const blockList = [];
    sections.value.push({
        id: crypto.randomUUID(),
        kind,
        pages: [{ id: crypto.randomUUID(), title: '', blocks: blockList }],
        outline: [blankReportSection(displayKind(kind))],
        hidden: [],
    });
}

function serialized() {
    sections.value.forEach(assignRowIds);

    return {
        sections: sections.value.map((section) => ({
            id: section.id,
            kind: section.kind,
            reportOrder: orderedBlocks(section.pages).map((block) => block.id),
            pages: section.pages.map((item) => ({
                id: item.id,
                title: item.title,
                blocks: item.blocks.map((block) => ({
                    id: block.id,
                    type: block.type,
                    label: block.label,
                    config: block.config ?? {},
                    reportStyle: block.reportStyle,
                })),
            })),
        })),
    };
}

function storedRows(rows) {
    return rows.map((row) => ({
        id: row.id,
        fields: row.blocks.map((block) => block.id),
    }));
}

function storedOutline(section) {
    ensureOutline(section);

    const storedNode = (node) => ({
        id: node.id,
        title: node.title ?? '',
        toc: Boolean(node.toc),
        rows: storedRows(node.rows ?? []),
        sections: (node.sections ?? []).map((child) => storedNode(child)),
    });

    return section.outline.map((node) => storedNode(node));
}

function placement() {
    sections.value.forEach(assignRowIds);

    return {
        sections: sections.value.map((section) => {
            const fields = reportFields(section);
            const hidden = hiddenFields(section);
            const rows = [];
            eachNode(section, (node) => rows.push(...node.rows));

            return {
                id: section.id,
                order: fields.map((block) => block.id),
                rows: storedRows(rows),
                groups: storedOutline(section),
                hidden: hidden.map((block) => block.id),
                styles: Object.fromEntries([...fields, ...hidden].map((block) => [block.id, block.reportStyle])),
            };
        }),
    };
}

const showApplyModal = ref(false);
const autosave = ref(readAutosavePreference());
const saveState = ref('idle');
let autosaveTimer = null;
let suspendAutosave = true;

function readAutosavePreference() {
    if (typeof localStorage === 'undefined') {
        return true;
    }
    const stored = localStorage.getItem('task-builder-autosave');

    return stored === null ? true : stored !== '0';
}

function scheduleAutosave() {
    if (suspendAutosave || !autosave.value || !props.canEdit || showApplyModal.value || !showBuilder.value) {
        return;
    }
    clearTimeout(autosaveTimer);
    autosaveTimer = setTimeout(() => persist({ automatic: true }), 800);
}

watch(autosave, (enabled) => {
    localStorage.setItem('task-builder-autosave', enabled ? '1' : '0');
    if (enabled) {
        scheduleAutosave();
    }
});

watch([sections, name, taskType, reportFormatId], scheduleAutosave, { deep: true });

const savedSnapshot = ref('');
const leaveOpen = ref(false);
let leaveAction = null;
let allowLeave = false;
let savingNavigation = false;
let removeLeaveGuard = () => {};

function editorSnapshot() {
    return JSON.stringify({
        name: name.value.trim(),
        definition: serialized(),
        placement: props.task ? placement() : null,
        task_type: taskType.value || null,
        report_format_id: reportFormatId.value || null,
    });
}

const dirty = computed(() => savedSnapshot.value !== '' && editorSnapshot() !== savedSnapshot.value);

function warnBeforeUnload(event) {
    if (!dirty.value) {
        return;
    }
    event.preventDefault();
    event.returnValue = '';
}

function requestLeave(action) {
    if (!dirty.value) {
        action();

        return;
    }
    leaveAction = action;
    leaveOpen.value = true;
}

function confirmLeave() {
    const action = leaveAction;
    leaveAction = null;
    leaveOpen.value = false;
    clearTimeout(autosaveTimer);
    suspendAutosave = true;
    allowLeave = true;
    action?.();
}

function cancelLeave() {
    leaveAction = null;
    leaveOpen.value = false;
}

function back() {
    requestLeave(() => router.visit(props.task ? '/tasks' : '/forms'));
}

function startBuilderDrag() {
    draggingBuilderItem.value = true;
}

function stopBuilderDrag() {
    draggingBuilderItem.value = false;
}

onMounted(() => {
    savedSnapshot.value = editorSnapshot();
    suspendAutosave = false;
    window.addEventListener('beforeunload', warnBeforeUnload);
    window.addEventListener('keydown', undoShortcut);
    window.addEventListener('dragstart', startBuilderDrag);
    window.addEventListener('dragend', stopBuilderDrag);
    window.addEventListener('drop', stopBuilderDrag);
    removeLeaveGuard = router.on('before', (event) => {
        const visit = event.detail.visit;
        if (visit.prefetch || allowLeave || savingNavigation || !dirty.value) {
            return;
        }
        event.preventDefault();
        requestLeave(() => router.visit(visit.url));
    });
});

onBeforeUnmount(() => {
    clearTimeout(autosaveTimer);
    window.removeEventListener('beforeunload', warnBeforeUnload);
    window.removeEventListener('keydown', undoShortcut);
    window.removeEventListener('dragstart', startBuilderDrag);
    window.removeEventListener('dragend', stopBuilderDrag);
    window.removeEventListener('drop', stopBuilderDrag);
    removeLeaveGuard();
});

function payload(applyTo = null) {
    return {
        name: name.value.trim(),
        definition: serialized(),
        placement: placement(),
        task_type: taskType.value || null,
        report_format_id: reportFormatId.value || null,
        ...(applyTo ? { apply_to: applyTo } : {}),
    };
}

function persist({ automatic = false, applyTo = null } = {}) {
    if (!props.canEdit || !showBuilder.value) {
        return;
    }
    if (automatic && (!autosave.value || showApplyModal.value)) {
        return;
    }
    if (!automatic && props.task?.id && published.value && !applyTo) {
        showApplyModal.value = true;

        return;
    }
    if (!props.task?.id && automatic && published.value) {
        return;
    }

    const sent = editorSnapshot();
    const url = props.task?.id ? `/task/${props.task.id}/builder` : `/forms/${props.form.id}`;
    const body = props.task?.id
        ? { ...payload(applyTo), ...(automatic ? { autosave: true } : {}) }
        : { name: name.value.trim(), definition: serialized() };

    saveState.value = 'saving';
    savingNavigation = true;
    router.put(url, body, {
        preserveState: automatic,
        preserveScroll: true,
        onSuccess: () => {
            savedSnapshot.value = sent;
            saveState.value = automatic ? 'saved' : 'idle';
        },
        onError: () => {
            saveState.value = 'error';
        },
        onFinish: () => {
            savingNavigation = false;
        },
    });
}

function save() {
    persist();
}

function startTask() {
    if (!identityReady.value) {
        return;
    }
    savingNavigation = true;
    router.post('/task/start', {
        name: name.value.trim(),
        task_type: taskType.value,
    }, {
        onFinish: () => {
            savingNavigation = false;
        },
    });
}

function saveWithScope(applyTo) {
    showApplyModal.value = false;
    persist({ applyTo });
}

const published = computed(() => props.form.status === 'published');

function publish() {
    savingNavigation = true;
    const options = { onFinish: () => { savingNavigation = false; } };
    if (props.task?.id) {
        router.post(`/task/${props.task.id}/builder/publish`, payload(), options);

        return;
    }
    router.post(`/forms/${props.form.id}/publish`, { name: name.value, definition: serialized() }, options);
}

function unpublish() {
    savingNavigation = true;
    const options = { onFinish: () => { savingNavigation = false; } };
    if (props.task?.id) {
        router.post(`/task/${props.task.id}/builder/unpublish`, payload(), options);

        return;
    }
    router.post(`/forms/${props.form.id}/unpublish`, { name: name.value, definition: serialized() }, options);
}

function duplicate() {
    savingNavigation = true;
    router.post(`/forms/${props.form.id}/duplicate`, {}, { onFinish: () => { savingNavigation = false; } });
}

const optionsText = computed({
    get() {
        return (selected.value?.config?.options ?? []).join(', ');
    },
    set(value) {
        if (!selected.value) {
            return;
        }
        selected.value.config = {
            ...(selected.value.config ?? {}),
            options: value.split(',').map((item) => item.trim()).filter(Boolean),
        };
    },
});

const columnsText = computed({
    get() {
        return (selected.value?.config?.columns ?? []).join(', ');
    },
    set(value) {
        if (!selected.value) {
            return;
        }
        selected.value.config = {
            ...(selected.value.config ?? {}),
            columns: value.split(',').map((item) => item.trim()).filter(Boolean),
        };
    },
});

function addDecisionOption() {
    if (!selected.value) {
        return;
    }
    selected.value.config.options.push({
        value: crypto.randomUUID(),
        label: 'Choice',
        pages: [{ id: crypto.randomUUID(), title: '', blocks: [] }],
    });
}

function removeDecisionOption(index) {
    const options = selected.value?.config?.options ?? [];
    if (options.length <= 1) {
        return;
    }
    const option = options[index];
    if (!option) {
        return;
    }
    rememberUndo();
    forgetIds((option.pages ?? []).flatMap((page) => page.blocks.flatMap((block) => treeIds(block))));
    options.splice(index, 1);
}
</script>

<template>
    <AppLayout :title="isNewTask ? 'New task' : (task ? 'Task builder' : 'Form builder')">
        <Head :title="name || (isNewTask ? 'New task' : (task ? 'Task builder' : 'Form builder'))" />
        <div class="flex flex-col gap-4 p-4 pb-28">
            <div>
                <Label for="form-name">{{ task ? 'Task name' : 'Form name' }}</Label>
                <Input id="form-name" v-model="name" :disabled="!canEdit" />
                <p v-if="task && page.props.errors?.name" class="mt-1 text-sm text-red-600">{{ page.props.errors.name }}</p>
                <div v-if="task" class="mt-3 grid gap-3" :class="task.id ? 'sm:grid-cols-2' : ''">
                    <div>
                        <Label for="task-type">Task type</Label>
                        <select id="task-type" v-model="taskType" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                            <option value="" disabled>Select a type</option>
                            <option v-for="(label, id) in taskTypes" :key="id" :value="id">{{ label }}</option>
                        </select>
                        <p v-if="page.props.errors?.task_type" class="mt-1 text-sm text-red-600">{{ page.props.errors.task_type }}</p>
                    </div>
                    <div v-if="task.id">
                        <Label for="report-format">Required report format</Label>
                        <select id="report-format" v-model="reportFormatId" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                            <option value="">Use the client format</option>
                            <option v-for="format in formats" :key="format.id" :value="format.id">{{ format.name }}</option>
                        </select>
                    </div>
                </div>
                <p v-if="page.props.flash?.success" class="mt-2 text-sm text-green-700">{{ page.props.flash.success }}</p>
                <div v-if="isNewTask" class="mt-4 flex flex-wrap items-center gap-3">
                    <Button type="button" variant="success" :disabled="!identityReady" @click="startTask">Continue</Button>
                    <p class="text-muted-foreground text-sm">The form opens after the name and type are set.</p>
                </div>
                <p v-else-if="task && !showBuilder" class="text-muted-foreground mt-3 text-sm">Enter a task name and type to edit the form.</p>
                <div v-if="!isNewTask" class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <p class="text-muted-foreground text-xs">
                        Status: {{ form.status }}
                        <span v-if="published"> · available when creating a job</span>
                        <span v-else-if="form.published_version_id"> · hidden from new jobs. Jobs that already use it keep their copy.</span>
                    </p>
                    <label v-if="canEdit && showBuilder" class="flex items-center gap-2 text-sm">
                        <Toggle v-model="autosave" label="Autosave" />
                        Autosave
                        <span v-if="autosave && saveState === 'saving'" class="text-muted-foreground text-xs">Saving…</span>
                        <span v-else-if="autosave && saveState === 'saved'" class="text-muted-foreground text-xs">Saved</span>
                        <span v-else-if="autosave && saveState === 'error'" class="text-xs text-red-600">Not saved</span>
                    </label>
                </div>
            </div>

            <template v-if="showBuilder">
            <div class="flex gap-1 border-b" role="tablist">
                <button
                    v-for="tab in [
                        { id: 'form', label: 'Form' },
                        { id: 'report', label: 'Report layout' },
                        { id: 'preview', label: 'Form Preview' },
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

            <div v-if="activeTab === 'form'" class="grid gap-4 lg:grid-cols-[220px_1fr_260px]">
                <Card class="lg:sticky lg:top-4 lg:z-10 lg:max-h-[calc(100dvh-7rem)] lg:self-start lg:overflow-y-auto">
                    <CardHeader><CardTitle>Field palette</CardTitle></CardHeader>
                    <CardContent>
                        <draggable
                            v-bind="dragScrollOptions"
                            :list="palette"
                            :group="{ name: 'form-builder', pull: 'clone', put: false }"
                            :sort="false"
                            :clone="cloneField"
                            item-key="type"
                            class="flex flex-col gap-2"
                        >
                            <template #item="{ element }">
                                <div class="flex cursor-grab items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                    <GripVertical class="text-muted-foreground size-4 shrink-0" />
                                    {{ element.label }}
                                </div>
                            </template>
                        </draggable>
                        <div class="mt-4 flex flex-col gap-2">
                            <Label>Add section</Label>
                            <Button
                                v-for="kind in addableKinds"
                                :key="kind"
                                variant="outline"
                                size="sm"
                                type="button"
                                @click="addSection(kind)"
                            >
                                {{ kind }}
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <div class="flex flex-col gap-4">
                    <Card v-for="section in sections" :key="section.id">
                        <CardHeader class="flex flex-row items-center justify-between space-y-0">
                            <CardTitle class="capitalize">{{ section.kind }}</CardTitle>
                            <button
                                v-if="canRemoveSection(section)"
                                type="button"
                                class="text-red-600 hover:text-red-700"
                                title="Remove section"
                                @click="askRemoveSection(section)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </CardHeader>
                        <CardContent class="flex flex-col gap-4">
                            <FormPagesEditor
                                :pages="section.pages"
                                :can-edit="canEdit"
                                :selected-id="selectedId"
                                :keep-one="true"
                                @select="selectedId = $event"
                                @added="onAdd(section, $event)"
                                @removed="forgetIds"
                                @before-change="rememberUndo"
                                @ask-remove-page="askRemovePage"
                                @ask-remove-field="askRemoveField"
                            />
                        </CardContent>
                    </Card>
                </div>

                <Card class="lg:sticky lg:top-4 lg:z-10 lg:max-h-[calc(100dvh-7rem)] lg:self-start lg:overflow-y-auto">
                    <CardHeader><CardTitle>Field settings</CardTitle></CardHeader>
                    <CardContent v-if="selected" class="flex flex-col gap-3">
                        <div>
                            <Label>Label</Label>
                            <Input v-model="selected.label" :disabled="!canEdit" />
                        </div>
                        <div v-if="supportsPlaceholder(selected.type, selected.config)">
                            <Label for="field-placeholder">Placeholder</Label>
                            <Input id="field-placeholder" v-model="selected.config.placeholder" maxlength="255" :placeholder="selected.label" :disabled="!canEdit" />
                            <p class="text-muted-foreground mt-1 text-xs">Leave blank to use the label.</p>
                        </div>
                        <label v-if="selected.type !== 'static'" class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle :model-value="Boolean(selected.config.required)" label="Required" @update:model-value="setRequired" />
                            Required
                        </label>
                        <div v-if="isPhotosField(selected.type)" class="grid grid-cols-2 gap-2">
                            <div>
                                <Label for="photo-min">Minimum</Label>
                                <Input id="photo-min" :model-value="selected.config.min" type="number" min="0" :disabled="!canEdit" @change="setPhotoMinimum" />
                            </div>
                            <div>
                                <Label for="photo-max">Maximum</Label>
                                <Input id="photo-max" :model-value="selected.config.max" type="number" min="1" :disabled="!canEdit" @change="setPhotoMaximum" />
                            </div>
                            <div class="col-span-2">
                                <Label for="photo-orientation">Orientation</Label>
                                <select id="photo-orientation" v-model="selected.config.orientation" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                                    <option value="landscape">Landscape</option>
                                    <option value="portrait">Portrait</option>
                                </select>
                                <p class="text-muted-foreground mt-1 text-xs">Photos are captured in this orientation. The camera shows a square guide that fills the width or height.</p>
                            </div>
                            <label class="col-span-2 flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                                <Toggle :model-value="Boolean(selected.config.frontPage)" label="Use for the report front page" @update:model-value="setFrontPagePhoto" />
                                Use for the report front page
                            </label>
                            <p class="text-muted-foreground col-span-2 text-xs">Only one photo field can be used. If this field allows more than one photo, the first photo is used.</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                            <Toggle v-model="selected.config.comment" label="Allow a comment" />
                            Allow a comment
                        </label>
                        <div>
                            <Label for="field-description">Description</Label>
                            <textarea
                                id="field-description"
                                v-model="selected.config.description"
                                rows="3"
                                maxlength="1000"
                                placeholder="Shown with the field"
                                class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm"
                                :disabled="!canEdit"
                            />
                        </div>
                        <div>
                            <Label for="field-tooltip">Tooltip</Label>
                            <Input id="field-tooltip" v-model="selected.config.tooltip" maxlength="255" placeholder="Shown from the help icon" :disabled="!canEdit" />
                        </div>
                        <div v-if="selected.type === 'decision'" class="flex flex-col gap-2">
                            <Label>Choices</Label>
                            <div v-for="(option, index) in selected.config.options" :key="option.value" class="flex items-center gap-2">
                                <Input v-model="option.label" :disabled="!canEdit" />
                                <Button variant="ghost" size="sm" type="button" :disabled="!canEdit || selected.config.options.length <= 1" @click="removeDecisionOption(index)">Remove</Button>
                            </div>
                            <Button variant="outline" size="sm" type="button" :disabled="!canEdit" @click="addDecisionOption">Add choice</Button>
                            <p class="text-muted-foreground text-xs">Each choice opens the pages under it. A page can contain another decision.</p>
                        </div>
                        <div v-if="selected.type === 'select'">
                            <Label>Options</Label>
                            <Input v-model="optionsText" placeholder="Comma separated" :disabled="!canEdit" />
                            <label class="mt-2 flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                                <Toggle v-model="selected.config.multiple" label="Allow more than one" />
                                Allow more than one
                            </label>
                            <Label class="mt-2">Control</Label>
                            <select v-model="selected.config.style" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="select">Dropdown</option>
                                <option value="radio">Radio</option>
                            </select>
                            <label class="mt-2 flex items-center gap-2 text-sm" :class="!canEdit && 'pointer-events-none opacity-60'">
                                <Toggle v-model="selected.config.allowOther" label="Include an Other answer" />
                                Include an Other answer
                            </label>
                        </div>
                        <div v-if="selected.type === 'table'">
                            <Label>Columns</Label>
                            <Input v-model="columnsText" placeholder="Comma separated" :disabled="!canEdit" />
                        </div>
                        <div v-if="selected.type === 'distance'">
                            <Label>Display scale</Label>
                            <select v-model="selected.config.scale" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="short">Short (mm / in)</option>
                                <option value="long">Long (m / ft)</option>
                            </select>
                        </div>
                    </CardContent>
                    <CardContent v-else class="text-muted-foreground text-sm">Select a field.</CardContent>
                </Card>
            </div>

            <Card v-if="activeTab === 'form'">
                <CardHeader><CardTitle>Previous versions</CardTitle></CardHeader>
                <CardContent class="flex flex-col gap-3">
                    <p class="text-muted-foreground text-sm">Removed fields can be put back with Undo. Published versions keep a copy of earlier fields so they can be added again.</p>
                    <p v-if="versions.length === 0" class="text-muted-foreground text-sm">Publish this task to keep a version you can restore fields from.</p>
                    <div v-for="version in versions" :key="version.id" class="rounded-md border p-3">
                        <button type="button" class="flex w-full items-center justify-between text-left text-sm font-medium" @click="openVersionId = openVersionId === version.id ? null : version.id">
                            <span>{{ formatVersionDate(version.published_at) }}</span>
                            <span class="text-muted-foreground text-xs">{{ versionMissingFields(version).length }} missing {{ versionMissingFields(version).length === 1 ? 'field' : 'fields' }}</span>
                        </button>
                        <div v-if="openVersionId === version.id" class="mt-3 flex flex-col gap-2">
                            <p v-if="versionMissingFields(version).length === 0" class="text-muted-foreground text-sm">Every field from this version is already on the form.</p>
                            <div v-for="item in versionMissingFields(version)" :key="item.id" class="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                                <span>
                                    {{ item.label }}
                                    <span class="text-muted-foreground">({{ item.type }})</span>
                                    <span v-if="item.pageTitle" class="text-muted-foreground"> · {{ item.pageTitle }}</span>
                                    <span v-if="item.parent?.optionLabel" class="text-muted-foreground"> · {{ item.parent.optionLabel }}</span>
                                </span>
                                <Button variant="outline" size="sm" type="button" :disabled="!canEdit" @click="restoreField(item)">Add back</Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div v-if="activeTab === 'report'" class="grid gap-4 lg:grid-cols-[1fr_260px]">
                <div class="flex flex-col gap-4">
                    <template v-for="section in sections" :key="section.id">
                        <Card>
                            <CardHeader>
                                <CardTitle class="capitalize">{{ section.kind }} report order</CardTitle>
                                <p class="text-muted-foreground text-sm">Every field sits in a section. Drag the grip to reorder. The arrow collapses a section, a subsection, or the field list. Drag a field to Not on report to leave it off the generated report.</p>
                            </CardHeader>
                            <CardContent>
                                <ReportOutlineEditor
                                    :outline="section.outline"
                                    :section-id="section.id"
                                    :can-edit="canEdit"
                                    :selected-id="selectedId"
                                    @select="selectedId = $event"
                                />
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle class="capitalize">{{ sections.length > 1 ? `${section.kind} · ` : '' }}Not on report</CardTitle>
                                <p class="text-muted-foreground text-sm">Drag a field here to leave it off the report. Drag it back onto a section to show it again. A front page photo can stay here and still be used on the cover.</p>
                            </CardHeader>
                            <CardContent>
                                <ReportHiddenFields
                                    :fields="hiddenFields(section)"
                                    :section-id="section.id"
                                    :can-edit="canEdit"
                                    :selected-id="selectedId"
                                    @select="selectedId = $event"
                                />
                            </CardContent>
                        </Card>
                    </template>
                </div>
                <Card class="lg:sticky lg:top-4 lg:z-10 lg:max-h-[calc(100dvh-7rem)] lg:self-start lg:overflow-y-auto">
                    <CardHeader><CardTitle>Placement</CardTitle></CardHeader>
                    <CardContent v-if="selected" class="flex flex-col gap-3">
                        <p class="text-sm font-medium">{{ selected.label }}</p>
                        <div>
                            <Label>Label</Label>
                            <select v-model="selected.reportStyle.label" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="top">Top</option>
                                <option value="left">Left</option>
                                <option value="none">None</option>
                            </select>
                        </div>
                        <div>
                            <Label>Value</Label>
                            <select v-model="selected.reportStyle.align" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="left">Left</option>
                                <option value="center">Center</option>
                                <option value="right">Right</option>
                            </select>
                        </div>
                        <div v-if="isPhotosField(selected.type)">
                            <Label>Photos</Label>
                            <select v-model="selected.reportStyle.photoLayout" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" @change="sharePhotoSetting('photoLayout')">
                                <option value="flow">Flow</option>
                                <option value="grid">Grid</option>
                            </select>
                            <div class="mt-2">
                                <Label>Across the row</Label>
                                <select v-model.number="selected.reportStyle.photoColumns" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" @change="sharePhotoSetting('photoColumns')">
                                    <option :value="1">1</option>
                                    <option :value="2">2</option>
                                    <option :value="3">3</option>
                                    <option :value="4">4</option>
                                </select>
                            </div>
                            <div class="mt-2">
                                <Label>Ratio</Label>
                                <select v-model="selected.reportStyle.photoRatio" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" @change="sharePhotoSetting('photoRatio')">
                                    <option v-for="ratio in PHOTO_RATIOS" :key="ratio" :value="ratio">{{ ratio }}</option>
                                </select>
                            </div>
                            <div class="mt-2">
                                <Label>Shared flow</Label>
                                <select :value="selected.reportStyle.flow || ''" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm" @change="setPhotoFlow">
                                    <option value="">This field only</option>
                                    <option v-for="flow in photoFlows" :key="flow.id" :value="flow.id">{{ flow.label }}</option>
                                    <option value="new">Start a shared flow</option>
                                </select>
                                <p class="text-muted-foreground mt-1 text-xs">Photos in one shared flow fill each line together, so a short field does not leave an empty space. The preview uses each field’s maximum.</p>
                            </div>
                        </div>
                        <div>
                            <Label>Text size</Label>
                            <select v-model="selected.reportStyle.textSize" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="sm">Small</option>
                                <option value="base">Normal</option>
                                <option value="lg">Large</option>
                            </select>
                        </div>
                        <div>
                            <Label>Tone</Label>
                            <select v-model="selected.reportStyle.tone" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                                <option value="default">Default</option>
                                <option value="muted">Muted</option>
                                <option value="accent">Accent</option>
                            </select>
                        </div>
                    </CardContent>
                    <CardContent v-else class="text-muted-foreground text-sm">Select a field in the report order. Page chrome lives on a report format.</CardContent>
                </Card>
            </div>

            <div v-if="activeTab === 'preview'" class="mx-auto w-full max-w-3xl">
                <FormPageWalker
                    :sections="sections"
                    :values="preview"
                    :comments="previewComments"
                    units="metric"
                    hint="Preview only. Answers are not saved."
                    empty-message="This form has no pages to preview."
                    preview
                />
            </div>
            </template>

            <div
                class="fixed right-0 bottom-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30"
                :class="draggingBuilderItem && 'pointer-events-none'"
            >
                <div class="flex flex-wrap items-center justify-center gap-3 py-3">
                    <Button type="button" variant="neutral" @click="back">
                        <SkipBack class="mr-1" />Back
                    </Button>
                    <Button v-if="canEdit && showBuilder" type="button" variant="neutral" :disabled="undoStack.length === 0" @click="undoLast">
                        <Undo2 class="mr-1" />Undo
                    </Button>
                    <Button v-if="canEdit && showBuilder" type="button" variant="success" @click="save">
                        <Save class="mr-1" />Save
                    </Button>
                    <Button v-if="canEdit && showBuilder && published" class="mr-2" type="button" variant="neutral" @click="unpublish">
                        <EyeOff class="mr-1" />Unpublish
                    </Button>
                    <Button v-else-if="canEdit && showBuilder" class="mr-2" type="button" variant="success" @click="publish">
                        <Upload class="mr-1" />Publish
                    </Button>
                    <Button v-if="canEdit && showBuilder" type="button" variant="neutral" @click="duplicate">
                        <Copy class="mr-1" />Duplicate
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
    <DeleteModal
        v-if="sectionPendingDelete"
        :show="true"
        item_type="section"
        :item_id="sectionPendingDelete.id"
        :name="sectionPendingDelete.name"
        confirm-text="Delete this section? Its pages and fields are removed."
        cancel-text="Cancel"
        delete-text="Delete"
        @delete="confirmRemoveSection"
        @close="sectionPendingDelete = null"
    />
    <DeleteModal
        v-if="fieldPendingDelete"
        :show="true"
        item_type="field"
        :item_id="fieldPendingDelete.block.id"
        :name="fieldPendingDelete.name"
        :confirm-text="fieldRemoveConfirm"
        cancel-text="Cancel"
        delete-text="Remove"
        @delete="confirmRemoveField"
        @close="fieldPendingDelete = null"
    />
    <DeleteModal
        v-if="pagePendingDelete"
        :show="true"
        item_type="page"
        :item_id="pagePendingDelete.pageId"
        :name="pagePendingDelete.name"
        confirm-text="Delete this page? Its fields move onto the neighboring page."
        cancel-text="Cancel"
        delete-text="Delete"
        @delete="confirmRemovePage"
        @close="pagePendingDelete = null"
    />
    <Modal :show="leaveOpen" max-width="lg" @close="cancelLeave">
        <div class="px-6 py-4">
            <h2 class="text-lg font-medium">Leave without saving?</h2>
            <p class="text-muted-foreground mt-2 text-sm">These changes have not been saved.</p>
            <div class="mt-4 flex justify-end gap-2">
                <Button type="button" variant="neutral" @click="cancelLeave">Stay</Button>
                <Button type="button" variant="destructive" @click="confirmLeave">Leave</Button>
            </div>
        </div>
    </Modal>
    <Modal :show="showApplyModal" max-width="lg" @close="showApplyModal = false">
        <div class="px-6 py-4">
            <h2 class="text-lg font-medium">Where should this save apply?</h2>
            <p class="text-muted-foreground mt-2 text-sm">The form and report layout are saved. Choose which jobs pick up this version.</p>
            <div class="mt-4 flex flex-col gap-2">
                <Button type="button" variant="outline" @click="saveWithScope('new')">New jobs only</Button>
                <Button type="button" variant="outline" @click="saveWithScope('open')">New and in-progress jobs</Button>
                <Button type="button" variant="outline" @click="saveWithScope('all')">All jobs, including finished ones</Button>
            </div>
            <p class="text-muted-foreground mt-3 text-xs">Open jobs are created or in progress. Completed and cancelled jobs change only if you choose all jobs.</p>
        </div>
        <div class="flex justify-end bg-gray-100 px-6 py-2 dark:bg-gray-700">
            <Button type="button" variant="neutral" @click="showApplyModal = false">Cancel</Button>
        </div>
    </Modal>
</template>
