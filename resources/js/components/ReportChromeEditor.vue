<script setup>
import { Node, mergeAttributes } from '@tiptap/core';
import { Table, TableKit } from '@tiptap/extension-table';
import TextAlign from '@tiptap/extension-text-align';
import { FontSize, TextStyle } from '@tiptap/extension-text-style';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    Bold,
    Heading1,
    Heading2,
    Italic,
    List,
    ListOrdered,
    Minus,
    Table as TableIcon,
    Underline,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';

import { reportChromeHasContent, reportTokenLabel, toEditorHtml } from '@/lib/reportChrome';

const ReportToken = Node.create({
    name: 'reportToken',
    group: 'inline',
    inline: true,
    atom: true,
    selectable: true,
    addAttributes() {
        return {
            token: {
                default: 'generated_date',
                parseHTML: (element) => element.getAttribute('data-report-token'),
                renderHTML: (attributes) => ({ 'data-report-token': attributes.token }),
            },
        };
    },
    parseHTML() {
        return [{ tag: 'span[data-report-token]' }];
    },
    renderHTML({ node, HTMLAttributes }) {
        return ['span', mergeAttributes(HTMLAttributes, { class: 'report-token' }), reportTokenLabel(node.attrs.token)];
    },
    addCommands() {
        return {
            insertReportToken: (token) => ({ commands }) => commands.insertContent({
                type: this.name,
                attrs: { token },
            }),
        };
    },
});

const ReportTable = Table.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            borders: {
                default: 'on',
                parseHTML: (element) => (element.getAttribute('data-borders') === 'off' ? 'off' : 'on'),
                renderHTML: (attributes) => ({
                    'data-borders': attributes.borders === 'off' ? 'off' : 'on',
                }),
            },
        };
    },
});

const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    modelValue: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    tall: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);
const revision = ref(0);

const editor = useEditor({
    content: toEditorHtml(props.modelValue),
    editable: !props.disabled,
    extensions: [
        StarterKit.configure({
            heading: { levels: [1, 2, 3] },
            blockquote: false,
            codeBlock: false,
            code: false,
            strike: false,
            link: false,
        }),
        TextStyle,
        FontSize,
        TextAlign.configure({
            types: ['heading', 'paragraph', 'tableCell', 'tableHeader'],
            alignments: ['left', 'center', 'right'],
        }),
        TableKit.configure({
            table: false,
        }),
        ReportTable.configure({
            resizable: true,
            HTMLAttributes: { class: 'report-chrome-table' },
        }),
        ReportToken,
    ],
    editorProps: {
        attributes: {
            id: props.id,
            'aria-label': props.label,
        },
    },
    onTransaction: () => {
        revision.value += 1;
    },
    onUpdate: ({ editor: current }) => {
        const html = current.getHTML();
        emit('update:modelValue', reportChromeHasContent(html) ? html : '');
    },
});

watch(() => props.modelValue, (value) => {
    const current = editor.value;

    if (!current) {
        return;
    }

    const next = toEditorHtml(value);
    const currentHtml = current.getHTML();

    if (next === currentHtml || (next === '<p></p>' && currentHtml === '<p><br></p>')) {
        return;
    }

    current.commands.setContent(next, { emitUpdate: false });
});

watch(() => props.disabled, (disabled) => {
    editor.value?.setEditable(!disabled);
});

function insertToken(token) {
    editor.value?.chain().focus().insertReportToken(token).run();
}

function markActive(name, attributes = undefined) {
    return revision.value >= 0 && (editor.value?.isActive(name, attributes) ?? false);
}

function alignActive(align) {
    return revision.value >= 0 && (editor.value?.isActive({ textAlign: align }) ?? false);
}

function tableActive() {
    return revision.value >= 0 && (editor.value?.isActive('table') ?? false);
}

function tableBordersOn() {
    return revision.value >= 0 && (editor.value?.getAttributes('table').borders || 'on') !== 'off';
}

function can(command) {
    return revision.value >= 0 && Boolean(editor.value?.can()?.[command]?.());
}

function run(action) {
    const current = editor.value;

    if (!current || props.disabled) {
        return;
    }

    action(current.chain().focus()).run();
}

function currentSize() {
    return revision.value >= 0 ? (editor.value?.getAttributes('textStyle').fontSize || '') : '';
}

function setSize(size) {
    run((chain) => (size ? chain.setFontSize(size) : chain.unsetFontSize()));
}

function toggleBorders() {
    const current = editor.value?.getAttributes('table').borders;
    run((chain) => chain.updateAttributes('table', { borders: current === 'off' ? 'on' : 'off' }));
}

defineExpose({ insertToken });
</script>

<template>
    <div class="overflow-hidden rounded-md border" :class="disabled && 'pointer-events-none opacity-60'">
        <div class="flex flex-wrap items-center gap-1 border-b px-2 py-1">
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('bold') && 'bg-muted'" title="Bold" @mousedown.prevent @click="run((chain) => chain.toggleBold())">
                <Bold class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('italic') && 'bg-muted'" title="Italic" @mousedown.prevent @click="run((chain) => chain.toggleItalic())">
                <Italic class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('underline') && 'bg-muted'" title="Underline" @mousedown.prevent @click="run((chain) => chain.toggleUnderline())">
                <Underline class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('heading', { level: 1 }) && 'bg-muted'" title="Heading" @mousedown.prevent @click="run((chain) => chain.toggleHeading({ level: 1 }))">
                <Heading1 class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('heading', { level: 2 }) && 'bg-muted'" title="Subheading" @mousedown.prevent @click="run((chain) => chain.toggleHeading({ level: 2 }))">
                <Heading2 class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('bulletList') && 'bg-muted'" title="Bullet list" @mousedown.prevent @click="run((chain) => chain.toggleBulletList())">
                <List class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="markActive('orderedList') && 'bg-muted'" title="Numbered list" @mousedown.prevent @click="run((chain) => chain.toggleOrderedList())">
                <ListOrdered class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" title="Horizontal line" @mousedown.prevent @click="run((chain) => chain.setHorizontalRule())">
                <Minus class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="alignActive('left') && 'bg-muted'" title="Align left" @mousedown.prevent @click="run((chain) => chain.setTextAlign('left'))">
                <AlignLeft class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="alignActive('center') && 'bg-muted'" title="Align center" @mousedown.prevent @click="run((chain) => chain.setTextAlign('center'))">
                <AlignCenter class="size-3.5" />
            </button>
            <button type="button" class="rounded-md border px-2 py-1" :class="alignActive('right') && 'bg-muted'" title="Align right" @mousedown.prevent @click="run((chain) => chain.setTextAlign('right'))">
                <AlignRight class="size-3.5" />
            </button>
            <select class="border-input bg-background h-7 rounded-md border px-2 text-xs" aria-label="Text size" :value="currentSize()" @change="setSize($event.target.value)">
                <option value="">Normal</option>
                <option value="0.875rem">Small</option>
                <option value="1.125rem">Large</option>
                <option value="1.25rem">Larger</option>
                <option value="1.5rem">Title</option>
            </select>
            <button type="button" class="rounded-md border px-2 py-1" :class="tableActive() && 'bg-muted'" title="Insert table" @mousedown.prevent @click="run((chain) => chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true }))">
                <TableIcon class="size-3.5" />
            </button>
        </div>
        <div v-if="tableActive()" class="flex flex-wrap items-center gap-1 border-b px-2 py-1">
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('addRowAfter')" @mousedown.prevent @click="run((chain) => chain.addRowAfter())">Add row</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('deleteRow')" @mousedown.prevent @click="run((chain) => chain.deleteRow())">Delete row</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('addColumnAfter')" @mousedown.prevent @click="run((chain) => chain.addColumnAfter())">Add column</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('deleteColumn')" @mousedown.prevent @click="run((chain) => chain.deleteColumn())">Delete column</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('toggleHeaderRow')" @mousedown.prevent @click="run((chain) => chain.toggleHeaderRow())">Header row</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('mergeCells')" @mousedown.prevent @click="run((chain) => chain.mergeCells())">Merge</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('splitCell')" @mousedown.prevent @click="run((chain) => chain.splitCell())">Split</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :class="tableBordersOn() && 'bg-muted'" title="Table borders" @mousedown.prevent @click="toggleBorders">Borders</button>
            <button type="button" class="rounded-md border px-2 py-1 text-xs" :disabled="!can('deleteTable')" @mousedown.prevent @click="run((chain) => chain.deleteTable())">Delete table</button>
        </div>
        <EditorContent :editor="editor" class="report-chrome-editor bg-background text-sm" :class="tall && 'report-chrome-editor-tall'" />
    </div>
</template>

<style>
.report-chrome-editor .ProseMirror {
    min-height: 4.5rem;
    padding: 0.5rem 0.75rem;
    outline: none;
}

.report-chrome-editor-tall .ProseMirror {
    min-height: 16rem;
}

.report-chrome-editor .ProseMirror p {
    margin: 0;
}

.report-chrome-editor .ProseMirror h1,
.report-chrome-editor .ProseMirror h2,
.report-chrome-editor .ProseMirror h3 {
    margin: 0.25rem 0;
    font-weight: 600;
}

.report-chrome-editor .ProseMirror h1 {
    font-size: 1.5rem;
}

.report-chrome-editor .ProseMirror h2 {
    font-size: 1.25rem;
}

.report-chrome-editor .ProseMirror ul,
.report-chrome-editor .ProseMirror ol {
    margin: 0.25rem 0;
    padding-left: 1.25rem;
}

.report-chrome-editor .ProseMirror hr {
    margin: 0.5rem 0;
    border-color: var(--border);
}

.report-chrome-editor .tableWrapper {
    overflow-x: auto;
}

.report-chrome-editor .report-chrome-table {
    width: 100%;
    margin: 0.5rem 0;
    border-collapse: collapse;
}

.report-chrome-editor .report-chrome-table td,
.report-chrome-editor .report-chrome-table th {
    min-width: 4rem;
    padding: 0.25rem 0.5rem;
    vertical-align: top;
}

.report-chrome-editor .report-chrome-table[data-borders='on'] td,
.report-chrome-editor .report-chrome-table[data-borders='on'] th {
    border: 1px solid var(--border);
}

.report-chrome-editor .report-chrome-table[data-borders='off'] td,
.report-chrome-editor .report-chrome-table[data-borders='off'] th {
    border: 0;
}

.report-chrome-editor .report-chrome-table th {
    background: var(--muted);
    font-weight: 600;
}

.report-chrome-editor .selectedCell {
    background: color-mix(in oklab, var(--primary) 12%, transparent);
}

.report-chrome-editor .report-token {
    display: inline-block;
    margin: 0 0.125rem;
    border: 1px solid var(--border);
    border-radius: 0.375rem;
    background: var(--muted);
    padding: 0 0.375rem;
    font-size: inherit;
    line-height: 1.25rem;
    vertical-align: baseline;
}
</style>
