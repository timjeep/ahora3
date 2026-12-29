<script setup>
import { nextTick, onBeforeUnmount, ref } from 'vue';
import draggable from 'vuedraggable';

import ReportOutlineNode from '@/components/ReportOutlineNode.vue';
import { Button } from '@/components/ui/button';
import { dragScrollOptions } from '@/lib/dragScroll';

const props = defineProps({
    outline: { type: Array, required: true },
    sectionId: { type: String, required: true },
    canEdit: { type: Boolean, default: true },
    selectedId: { type: String, default: null },
});

const emit = defineEmits(['select']);

const freshId = ref(null);
let freshTimer = null;

function markFresh(id) {
    freshId.value = null;
    nextTick(() => {
        freshId.value = id;
    });
    clearTimeout(freshTimer);
    freshTimer = setTimeout(() => {
        if (freshId.value === id) {
            freshId.value = null;
        }
    }, 1800);
}

onBeforeUnmount(() => clearTimeout(freshTimer));

function addSection() {
    const id = crypto.randomUUID();
    props.outline.push({
        id,
        title: 'Section',
        toc: true,
        rows: [],
        sections: [],
    });
    markFresh(id);
}

function neighbor(node) {
    const index = props.outline.findIndex((item) => item.id === node.id);

    if (index < 0 || props.outline.length < 2) {
        return null;
    }

    return props.outline[index === 0 ? 1 : index - 1];
}

function neighborLabel(node) {
    const target = neighbor(node);
    const title = (target?.title ?? '').trim();

    return title ? `“${title}”` : 'the section above';
}

function removeSection(node) {
    const index = props.outline.findIndex((item) => item.id === node.id);
    const target = neighbor(node);

    if (index < 0 || !target) {
        return;
    }

    target.sections.push(...(node.sections ?? []));
    target.rows.push(...(node.rows ?? []).filter((row) => (row.blocks ?? []).length > 0));
    props.outline.splice(index, 1);
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <draggable
            v-bind="dragScrollOptions"
            :list="outline"
            item-key="id"
            handle=".section-drag"
            :disabled="!canEdit"
            :animation="150"
            class="flex flex-col gap-4"
        >
            <template #item="{ element }">
                <ReportOutlineNode
                    :node="element"
                    :section-id="sectionId"
                    :can-edit="canEdit"
                    :selected-id="selectedId"
                    :fresh-id="freshId"
                    :removable="outline.length > 1"
                    :merge-label="neighborLabel(element)"
                    :mark-fresh="markFresh"
                    @select="emit('select', $event)"
                    @remove="removeSection(element)"
                />
            </template>
        </draggable>
        <Button v-if="canEdit" type="button" size="sm" variant="outline" class="self-start" @click="addSection">Add section</Button>
    </div>
</template>
