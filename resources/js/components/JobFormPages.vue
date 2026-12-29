<script setup>
import { RotateCcw } from 'lucide-vue-next';

import FieldHint from '@/components/FieldHint.vue';
import FormFieldControl from '@/components/FormFieldControl.vue';
import PhotoCapture from '@/components/PhotoCapture.vue';
import PhotoPreview from '@/components/PhotoPreview.vue';
import { fieldPlaceholder, selectPrompt } from '@/lib/fieldHints';
import { isPhotosField, photoLimits, photoOrientation, photoRequirement, photoTileClass } from '@/lib/photos';
import JobFormPages from '@/components/JobFormPages.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps({
    pages: { type: Array, required: true },
    instance: { type: Object, required: true },
    values: { type: Object, required: true },
    comments: { type: Object, required: true },
    units: { type: String, default: 'metric' },
    preview: { type: Boolean, default: false },
    inlineDecisions: { type: Boolean, default: true },
    photos: { type: Object, default: () => ({}) },
    deletedPhotos: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['upload', 'change', 'remove', 'restore', 'edit', 'versions', 'removed']);

function noteChange(block) {
    emit('change', { block, instance: props.instance });
}

const objectTypes = new Set([
    'longtext', 'time', 'datetime', 'phone', 'email', 'range', 'distance', 'ohms',
    'issues', 'grounding', 'electrical', 'pipe', 'deload', 'battery', 'bom', 'decision',
]);

function usesControl(block) {
    return objectTypes.has(block.type) || (block.type === 'select' && (block.config?.multiple || block.config?.style === 'radio' || block.config?.allowOther));
}

function storageKey(block) {
    return `${block.id}|${props.instance.equipment_type ?? ''}|${props.instance.equipment_id ?? ''}`;
}

function valueOf(block) {
    const key = storageKey(block);
    if (props.values[key] === undefined) {
        props.values[key] = usesControl(block) ? {} : block.type === 'boolean' ? false : block.type === 'table' ? [] : '';
    }

    return key;
}

function chosenOption(block) {
    const selected = props.values[valueOf(block)]?.option;

    return (block.config?.options ?? []).find((option) => option.value === selected) ?? null;
}

function choose(block, option) {
    props.values[valueOf(block)] = { option: option.value };
    noteChange(block);
}

function tableRows(block) {
    const key = valueOf(block);
    if (!Array.isArray(props.values[key])) {
        props.values[key] = [];
    }

    return props.values[key];
}

function addRow(block) {
    const columns = block.config?.columns ?? [];
    tableRows(block).push(columns.map(() => ''));
    noteChange(block);
}

function photoCount(block) {
    const value = props.values[storageKey(block)];
    if (!value || typeof value !== 'object') {
        return 0;
    }
    if (Array.isArray(value.media_ids)) {
        return value.media_ids.length;
    }

    return value.media_id ? 1 : 0;
}

function photoIds(block) {
    const value = props.values[storageKey(block)];

    if (!value || typeof value !== 'object') {
        return [];
    }

    if (Array.isArray(value.media_ids)) {
        return value.media_ids;
    }

    return value.media_id ? [value.media_id] : [];
}

function previewPhotos(block) {
    return photoIds(block)
        .map((id) => props.photos[id])
        .filter((photo) => photo?.url);
}

function showPhotoCapture(block) {
    if (props.preview) {
        return true;
    }

    return photoCount(block) < photoLimits(block.config).max;
}

function removedPhotos(block) {
    const ids = props.deletedPhotos[storageKey(block)];

    if (!Array.isArray(ids)) {
        return [];
    }

    return ids
        .map((id) => props.photos[id])
        .filter((photo) => photo?.url);
}

</script>

<template>
    <div class="flex flex-col gap-3">
        <div v-for="item in pages" :key="item.id" class="flex flex-col gap-3">
            <h4 v-if="item.title" class="text-sm font-medium">{{ item.title }}</h4>
            <div v-for="block in item.blocks" :key="`${block.id}-${instance.equipment_id}`">
                <template v-if="block.type === 'static'">
                    <FieldHint :block="block" plain />
                </template>
                <template v-else>
                    <FieldHint :block="block" />
                    <div v-if="block.type === 'decision'" class="mt-2 flex flex-col gap-2">
                        <label v-for="option in block.config?.options ?? []" :key="option.value" class="flex items-center gap-2 text-sm">
                            <input
                                type="radio"
                                :name="storageKey(block)"
                                :checked="values[valueOf(block)]?.option === option.value"
                                @change="choose(block, option)"
                            />
                            {{ option.label }}
                        </label>
                        <div v-if="inlineDecisions && chosenOption(block)" class="ml-4 border-l pl-3">
                            <JobFormPages
                                :pages="chosenOption(block).pages ?? []"
                                :instance="instance"
                                :values="values"
                                :comments="comments"
                                :units="units"
                                :preview="preview"
                                :inline-decisions="inlineDecisions"
                                :photos="photos"
                                :deleted-photos="deletedPhotos"
                                @upload="emit('upload', $event)"
                                @change="emit('change', $event)"
                                @remove="emit('remove', $event)"
                                @restore="emit('restore', $event)"
                                @edit="emit('edit', $event)"
                                @versions="emit('versions', $event)"
                                @removed="emit('removed', $event)"
                            />
                        </div>
                        <p v-else-if="chosenOption(block) && (chosenOption(block).pages ?? []).length" class="text-muted-foreground mt-2 text-xs">
                            This choice continues on the next page.
                        </p>
                    </div>
                    <FormFieldControl
                        v-else-if="usesControl(block)"
                        :model-value="values[valueOf(block)]"
                        :block="block"
                        :units="units"
                        @update:model-value="values[valueOf(block)] = $event; noteChange(block)"
                    />
                    <Input
                        v-else-if="block.type === 'text' || block.type === 'number' || block.type === 'date'"
                        :model-value="values[valueOf(block)]"
                        :type="block.type === 'number' ? 'number' : block.type === 'date' ? 'datetime-local' : 'text'"
                        :placeholder="fieldPlaceholder(block)"
                        @update:model-value="values[valueOf(block)] = $event; noteChange(block)"
                    />
                    <input
                        v-else-if="block.type === 'boolean'"
                        v-model="values[valueOf(block)]"
                        type="checkbox"
                        class="mt-2"
                        @change="noteChange(block)"
                    />
                    <select
                        v-else-if="block.type === 'select'"
                        v-model="values[valueOf(block)]"
                        class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                        @change="noteChange(block)"
                    >
                        <option value="">{{ selectPrompt(block) }}</option>
                        <option v-for="option in block.config?.options ?? []" :key="option" :value="option">{{ option }}</option>
                    </select>
                    <template v-else-if="isPhotosField(block.type)">
                        <div class="mt-2 flex flex-wrap items-start gap-2">
                            <PhotoPreview
                                :photos="previewPhotos(block)"
                                :removable="!preview"
                                :editable="!preview"
                                :orientation="photoOrientation(block.config)"
                                @remove="emit('remove', { block, instance, mediaId: $event })"
                                @edit="emit('edit', { block, instance, mediaId: $event })"
                                @versions="emit('versions', { block, instance, mediaId: $event })"
                            />
                            <PhotoCapture
                                v-if="showPhotoCapture(block)"
                                :disabled="preview"
                                :multiple="photoLimits(block.config).max > 1"
                                :orientation="photoOrientation(block.config)"
                                @files="emit('upload', { block, instance, files: $event })"
                            />
                            <button
                                v-if="!preview && removedPhotos(block).length"
                                type="button"
                                class="text-muted-foreground flex shrink-0 flex-col items-center justify-center gap-1 rounded-md border border-dashed text-xs"
                                :class="photoTileClass(photoOrientation(block.config))"
                                @click="emit('removed', { block, instance })"
                            >
                                <RotateCcw class="size-4" />
                                Removed
                            </button>
                        </div>
                        <p class="text-muted-foreground mt-1 text-xs">
                            {{ photoOrientation(block.config) === 'portrait' ? 'Portrait' : 'Landscape' }}
                            · {{ photoRequirement(block.config) }}
                            <span v-if="photoCount(block)"> · {{ photoCount(block) }} selected</span>
                        </p>
                    </template>
                    <div v-else-if="block.type === 'table'" class="mt-2 flex flex-col gap-2">
                        <div v-for="(row, rowIndex) in tableRows(block)" :key="rowIndex" class="flex gap-2">
                            <Input
                                v-for="(column, columnIndex) in (block.config?.columns ?? [])"
                                :key="columnIndex"
                                :model-value="row[columnIndex]"
                                :placeholder="column"
                                @update:model-value="row[columnIndex] = $event; noteChange(block)"
                            />
                        </div>
                        <Button type="button" variant="outline" size="sm" @click="addRow(block)">Add row</Button>
                    </div>
                    <p v-else class="text-muted-foreground text-sm">{{ block.label }}</p>
                    <Input
                        v-if="block.config?.comment"
                        :model-value="comments[valueOf(block)]"
                        class="mt-2"
                        placeholder="Comment"
                        @update:model-value="comments[valueOf(block)] = $event; noteChange(block)"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
