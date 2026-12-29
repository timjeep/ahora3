<script setup>
import { GripVertical, Trash2 } from 'lucide-vue-next';
import draggable from 'vuedraggable';

import FormPagesEditor from '@/components/FormPagesEditor.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dragScrollOptions } from '@/lib/dragScroll';
import { isRequiredField } from '@/lib/requiredFields';

defineProps({
    pages: { type: Array, required: true },
    canEdit: { type: Boolean, default: true },
    selectedId: { type: String, default: null },
    keepOne: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'added', 'removed', 'ask-remove-page', 'ask-remove-field', 'before-change']);

function added(event, blocks) {
    const cloned = event.item?._underlying_vm_;
    const block = cloned?.id ? cloned : blocks[event.newIndex] ?? blocks.at(-1);

    if (block?.id) {
        emit('added', block);
    }
}

function removeBlock(blocks, block) {
    emit('ask-remove-field', { blocks, block });
}

function addPage(pages) {
    pages.push({ id: crypto.randomUUID(), title: '', blocks: [] });
}

function pagesOf(option) {
    if (!Array.isArray(option.pages)) {
        option.pages = [];
    }

    return option.pages;
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <draggable
            v-bind="dragScrollOptions"
            :list="pages"
            item-key="id"
            handle=".page-drag"
            :disabled="!canEdit"
            :animation="150"
            class="flex flex-col gap-4"
        >
            <template #item="{ element: item }">
                <div class="rounded-md border p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span
                                class="page-drag text-muted-foreground inline-flex cursor-grab touch-none active:cursor-grabbing"
                                :class="!canEdit && 'pointer-events-none opacity-40'"
                                role="button"
                                aria-label="Drag page"
                            >
                                <GripVertical class="size-4" />
                            </span>
                            <span class="text-sm font-medium">Page</span>
                        </div>
                        <button
                            type="button"
                            class="text-red-600 hover:text-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                            title="Remove page"
                            :disabled="!canEdit || (keepOne && pages.length <= 1)"
                            @click="emit('ask-remove-page', { pages, page: item, keepOne })"
                        >
                            <Trash2 class="h-4 w-4" />
                        </button>
                    </div>
                    <Input v-model="item.title" class="mb-2" placeholder="Page title" :disabled="!canEdit" />
                    <draggable
                        v-bind="dragScrollOptions"
                        :list="item.blocks"
                        group="form-builder"
                        item-key="id"
                        handle=".field-drag"
                        :disabled="!canEdit"
                        :animation="150"
                        class="flex min-h-16 flex-col gap-2"
                        @add="added($event, item.blocks)"
                    >
                        <template #item="{ element }">
                            <div class="rounded-md border p-2" :class="selectedId === element.id && 'border-primary'">
                                <div class="flex items-center justify-between gap-2 text-sm" @click.stop="emit('select', element.id)">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="field-drag text-muted-foreground inline-flex shrink-0 cursor-grab touch-none active:cursor-grabbing"
                                            :class="!canEdit && 'pointer-events-none opacity-40'"
                                            role="button"
                                            aria-label="Drag field"
                                        >
                                            <GripVertical class="size-4" />
                                        </span>
                                        <span>
                                            {{ element.label }}
                                            <span v-if="isRequiredField(element)" class="text-muted-foreground">*</span>
                                            <span class="text-muted-foreground">({{ element.type }})</span>
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        class="text-red-600 hover:text-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                                        title="Remove field"
                                        aria-label="Remove field"
                                        :disabled="!canEdit"
                                        @click.stop="removeBlock(item.blocks, element)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                                <div v-if="element.type === 'decision'" class="mt-2 ml-3 flex flex-col gap-3 border-l pl-3">
                                    <div v-for="option in element.config?.options ?? []" :key="option.value" class="flex flex-col gap-2">
                                        <p class="text-sm font-medium">{{ option.label || 'Choice' }}</p>
                                        <FormPagesEditor
                                            :pages="pagesOf(option)"
                                            :can-edit="canEdit"
                                            :selected-id="selectedId"
                                            :keep-one="false"
                                            @select="emit('select', $event)"
                                            @added="emit('added', $event)"
                                            @removed="emit('removed', $event)"
                                            @before-change="emit('before-change')"
                                            @ask-remove-page="emit('ask-remove-page', $event)"
                                            @ask-remove-field="emit('ask-remove-field', $event)"
                                        />
                                    </div>
                                </div>
                            </div>
                        </template>
                    </draggable>
                </div>
            </template>
        </draggable>
        <Button variant="outline" size="sm" type="button" :disabled="!canEdit" @click="addPage(pages)">Add page</Button>
    </div>
</template>
