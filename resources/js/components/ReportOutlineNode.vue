<script setup>
import { ChevronDown, ChevronRight, GripVertical, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import draggable from 'vuedraggable';

import DeleteModal from '@/components/DeleteModal.vue';
import ReportLayoutEditor from '@/components/ReportLayoutEditor.vue';
import { Button } from '@/components/ui/button';
import Toggle from '@/components/ui/checkbox/Toggle.vue';
import { Input } from '@/components/ui/input';
import { dragScrollOptions } from '@/lib/dragScroll';

defineOptions({ name: 'ReportOutlineNode' });

const props = defineProps({
    node: { type: Object, required: true },
    sectionId: { type: String, required: true },
    canEdit: { type: Boolean, default: true },
    selectedId: { type: String, default: null },
    freshId: { type: String, default: null },
    depth: { type: Number, default: 0 },
    removable: { type: Boolean, default: false },
    markFresh: { type: Function, required: true },
    mergeLabel: { type: String, default: '' },
});

const emit = defineEmits(['select', 'remove']);

const open = ref(true);
const fieldsOpen = ref(true);
const pendingDelete = ref(false);
const root = ref(null);
const subsectionGroupName = computed(() => `report-subsections-${props.sectionId}`);

if (!Array.isArray(props.node.sections)) {
    props.node.sections = [];
}

if (!Array.isArray(props.node.rows)) {
    props.node.rows = [];
}

watch(() => props.freshId, (id) => {
    if (id !== props.node.id) {
        return;
    }

    nextTick(() => root.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
});

function allowDrop(event) {
    return !(event.dragged && event.to && event.dragged.contains(event.to));
}

function hasContent(node) {
    if ((node.rows ?? []).some((row) => (row.blocks ?? []).length > 0)) {
        return true;
    }

    return (node.sections ?? []).length > 0;
}

function adoptContents(parent, child) {
    const index = (parent.sections ?? []).findIndex((item) => item.id === child.id);
    const children = [...(child.sections ?? [])];
    const rows = (child.rows ?? []).filter((row) => (row.blocks ?? []).length > 0);

    if (index >= 0) {
        parent.sections.splice(index, 1, ...children);
    } else {
        parent.sections.push(...children);
    }

    parent.rows.push(...rows);
}

function addSubsection() {
    if (!Array.isArray(props.node.sections)) {
        props.node.sections = [];
    }

    const id = crypto.randomUUID();
    open.value = true;
    props.node.sections.unshift({
        id,
        title: 'Subsection',
        toc: true,
        rows: [],
        sections: [],
    });
    props.markFresh(id);
}

function removeChild(child) {
    adoptContents(props.node, child);
    open.value = true;
    fieldsOpen.value = true;
}

function askRemove() {
    if (!hasContent(props.node)) {
        emit('remove');

        return;
    }

    pendingDelete.value = true;
}

function confirmRemove() {
    pendingDelete.value = false;
    emit('remove');
}
</script>

<template>
    <div
        class="rounded-md border p-3"
        ref="root"
        :class="[
            depth ? 'border-primary/40 ml-6 border-dashed' : '',
            freshId === node.id ? 'ring-primary ring-2' : '',
        ]"
    >
        <div class="flex flex-wrap items-center gap-2" :class="open && 'mb-3'">
            <span
                class="text-muted-foreground inline-flex cursor-grab touch-none active:cursor-grabbing"
                :class="[depth ? 'subsection-drag' : 'section-drag', !canEdit && 'pointer-events-none opacity-40']"
                role="button"
                :aria-label="depth ? 'Drag subsection' : 'Drag section'"
            >
                <GripVertical class="size-4" />
            </span>
            <button
                type="button"
                class="text-muted-foreground hover:bg-muted inline-flex size-7 items-center justify-center rounded-md"
                :aria-expanded="open"
                :aria-label="open ? `Collapse ${depth ? 'subsection' : 'section'}` : `Expand ${depth ? 'subsection' : 'section'}`"
                @click="open = !open"
            >
                <ChevronDown v-if="open" class="size-4" />
                <ChevronRight v-else class="size-4" />
            </button>
            <Input v-model="node.title" class="h-8 min-w-40 flex-1" :placeholder="depth ? 'Subsection' : 'Section'" :disabled="!canEdit" />
            <div class="flex items-center gap-2" :class="!canEdit && 'pointer-events-none opacity-60'">
                <Toggle v-model="node.toc" label="Include in contents" />
                <span class="text-muted-foreground text-xs">Contents</span>
            </div>
            <Button v-if="canEdit" type="button" size="sm" variant="outline" @click="addSubsection">Add subsection</Button>
            <button
                v-if="canEdit && removable"
                type="button"
                class="text-red-600 hover:text-red-700"
                :title="depth ? 'Remove subsection' : 'Remove section'"
                @click="askRemove"
            >
                <Trash2 class="size-4" />
            </button>
        </div>
        <div v-show="open" class="flex flex-col gap-3">
            <draggable
                v-bind="dragScrollOptions"
                :list="node.sections"
                item-key="id"
                handle=".subsection-drag"
                :group="{ name: subsectionGroupName, pull: true, put: true }"
                :disabled="!canEdit"
                :animation="150"
                :move="allowDrop"
                class="flex flex-col gap-3"
            >
                <template #item="{ element }">
                    <ReportOutlineNode
                        :node="element"
                        :section-id="sectionId"
                        :can-edit="canEdit"
                        :selected-id="selectedId"
                        :fresh-id="freshId"
                        :depth="depth + 1"
                        :removable="true"
                        :mark-fresh="markFresh"
                        @select="emit('select', $event)"
                        @remove="removeChild(element)"
                    />
                </template>
            </draggable>
            <div>
                <button
                    v-if="node.sections?.length"
                    type="button"
                    class="text-muted-foreground mb-2 flex items-center gap-1 text-xs font-medium"
                    :aria-expanded="fieldsOpen"
                    :aria-label="fieldsOpen ? 'Collapse fields' : 'Expand fields'"
                    @click="fieldsOpen = !fieldsOpen"
                >
                    <ChevronDown v-if="fieldsOpen" class="size-3.5" />
                    <ChevronRight v-else class="size-3.5" />
                    Fields
                </button>
                <div v-show="!node.sections?.length || fieldsOpen">
                    <ReportLayoutEditor
                        :rows="node.rows"
                        :section-id="sectionId"
                        :can-edit="canEdit"
                        :selected-id="selectedId"
                        @select="emit('select', $event)"
                    />
                </div>
            </div>
        </div>
        <DeleteModal
            v-if="pendingDelete"
            :show="true"
            :item_type="depth ? 'subsection' : 'section'"
            :item_id="node.id"
            :name="node.title || (depth ? 'Subsection' : 'Section')"
            :confirm-text="depth
                ? 'Delete this subsection? Its fields and subsections move into the parent, in the same arrangement.'
                : `Delete this section? Its fields and subsections move into ${mergeLabel || 'the section above'}, in the same arrangement.`"
            cancel-text="Cancel"
            delete-text="Delete"
            @delete="confirmRemove"
            @close="pendingDelete = false"
        />
    </div>
</template>
