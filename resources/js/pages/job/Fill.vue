<script setup>
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';

import FormPageWalker from '@/components/FormPageWalker.vue';
import PhotoChoice from '@/components/PhotoChoice.vue';
import PhotoEditor from '@/components/PhotoEditor.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { isPhotosField, photoLimits } from '@/lib/photos';
import { pngBlob, putPhoto } from '@/lib/photoUpload';

const props = defineProps({
    job: { type: Object, required: true },
    tasks: { type: Array, default: () => [] },
    activeTaskId: { type: String, default: null },
    sections: { type: Array, default: () => [] },
    answers: { type: Array, default: () => [] },
    photos: { type: Object, default: () => ({}) },
    deletedPhotos: { type: Object, default: () => ({}) },
    units: { type: String, default: 'metric' },
});

function keyFor(blockId, equipmentType, equipmentId) {
    return `${blockId}|${equipmentType ?? ''}|${equipmentId ?? ''}`;
}

function deletedPhotoLists(source) {
    if (!source || Array.isArray(source)) {
        return {};
    }

    return Object.fromEntries(Object.entries(source).map(([key, ids]) => [key, Array.isArray(ids) ? [...ids] : []]));
}

const objectTypes = new Set([
    'longtext', 'time', 'datetime', 'phone', 'email', 'range', 'distance', 'ohms',
    'issues', 'grounding', 'electrical', 'pipe', 'deload', 'battery', 'bom', 'decision',
]);

function usesControl(block) {
    return objectTypes.has(block.type) || (block.type === 'select' && (block.config?.multiple || block.config?.style === 'radio' || block.config?.allowOther));
}

const values = reactive({});
const comments = reactive({});
const photos = reactive({ ...props.photos });
const deletedPhotos = reactive(deletedPhotoLists(props.deletedPhotos));
const saveState = ref('');
const saveError = ref('');
const pending = new Map();
const editingPhoto = ref(null);
const versionPhoto = ref(null);
const removedChoice = ref(null);
const blobUrls = new Set();
props.answers.forEach((answer) => {
    const key = keyFor(answer.block_id, answer.equipment_type, answer.equipment_id);
    const value = answer.value ?? {};
    comments[key] = value.comment ?? '';

    if (answerBlockType(answer.block_id) === 'decision') {
        values[key] = { option: value.option ?? '' };
    } else if (value && typeof value === 'object' && (value.options || value.other || value.mm !== undefined || value.milliohms !== undefined || value.items || value.points || value.runs || value.lines || value.strings || value.length_mm !== undefined || value.media_ids)) {
        values[key] = value;
    } else {
        values[key] = value.text
            ?? value.checked
            ?? value.option
            ?? value.rows
            ?? value
            ?? '';
    }
});

function blockType(blockId, pages) {
    for (const item of pages ?? []) {
        for (const block of item.blocks ?? []) {
            if (block.id === blockId) {
                return block.type;
            }

            if (block.type === 'decision') {
                for (const option of block.config?.options ?? []) {
                    const found = blockType(blockId, option.pages ?? []);

                    if (found) {
                        return found;
                    }
                }
            }
        }
    }

    return null;
}

function answerBlockType(blockId) {
    for (const section of props.sections) {
        const found = blockType(blockId, section.pages);

        if (found) {
            return found;
        }
    }

    return null;
}

function valueOf(block, instance) {
    const key = keyFor(block.id, instance.equipment_type, instance.equipment_id);

    if (values[key] === undefined) {
        values[key] = usesControl(block) ? {} : block.type === 'boolean' ? false : block.type === 'table' ? [] : '';
    }

    return key;
}

function payloadValue(block, raw) {
    if (block.type === 'decision') {
        return { option: raw?.option ?? '' };
    }

    if (usesControl(block) && raw && typeof raw === 'object' && !Array.isArray(raw)) {
        return { ...raw };
    }

    if (block.type === 'boolean') {
        return { checked: !!raw };
    }

    if (block.type === 'select') {
        return { option: raw };
    }

    if (block.type === 'table') {
        return { rows: raw };
    }

    if (isPhotosField(block.type)) {
        const ids = Array.isArray(raw?.media_ids) ? raw.media_ids : (raw?.media_id ? [raw.media_id] : []);

        return { media_ids: ids.slice(0, photoLimits(block.config).max) };
    }

    return { text: raw ?? '' };
}

function sectionKindFor(blockId) {
    for (const section of props.sections) {
        if (blockType(blockId, section.pages)) {
            return section.kind;
        }
    }

    return 'site';
}

function answerPayload(block, instance) {
    const key = keyFor(block.id, instance.equipment_type, instance.equipment_id);
    const value = payloadValue(block, values[key]);

    if (block.config?.comment) {
        value.comment = comments[key] ?? '';
    }

    return {
        block_id: block.id,
        section_kind: sectionKindFor(block.id),
        equipment_type: instance.equipment_type,
        equipment_id: instance.equipment_id,
        value,
    };
}

async function saveAnswer(block, instance) {
    saveState.value = 'saving';
    saveError.value = '';

    try {
        await axios.put(`/job/${props.job.id}/answer`, answerPayload(block, instance));
        saveState.value = 'saved';
    } catch (error) {
        saveState.value = 'error';
        saveError.value = 'This answer could not be saved.';

        throw error;
    }
}

function queueSave(block, instance) {
    const key = keyFor(block.id, instance.equipment_type, instance.equipment_id);
    clearTimeout(pending.get(key));
    pending.set(key, setTimeout(() => {
        pending.delete(key);
        saveAnswer(block, instance).catch(() => {});
    }, 400));
}

async function finishFill() {
    await flushSaves();
    router.visit(`/job/${props.job.id}/work`);
}

async function completeFill() {
    await flushSaves();
    router.post(`/job/${props.job.id}/complete`, { task: props.activeTaskId });
}

async function flushSaves() {
    const waits = [];
    pending.forEach((timer, key) => {
        clearTimeout(timer);
        pending.delete(key);
        const [blockId, equipmentType, equipmentId] = key.split('|');
        const block = findBlock(blockId);

        if (block) {
            waits.push(saveAnswer(block, { equipment_type: equipmentType || null, equipment_id: equipmentId || null }));
        }
    });
    await Promise.all(waits);
}

function findBlock(blockId) {
    for (const section of props.sections) {
        const block = findBlockInPages(blockId, section.pages);

        if (block) {
            return block;
        }
    }

    return null;
}

function findBlockInPages(blockId, pages) {
    for (const item of pages ?? []) {
        for (const block of item.blocks ?? []) {
            if (block.id === blockId) {
                return block;
            }

            if (block.type === 'decision') {
                for (const option of block.config?.options ?? []) {
                    const found = findBlockInPages(blockId, option.pages ?? []);

                    if (found) {
                        return found;
                    }
                }
            }
        }
    }

    return null;
}

async function upload(block, instance, files) {
    const max = photoLimits(block.config).max;
    const incoming = Array.from(files ?? []).filter((file) => file.type.startsWith('image/'));

    if (incoming.length === 0) {
        return;
    }

    const key = valueOf(block, instance);
    const current = values[key];
    const existing = Array.isArray(current?.media_ids) ? current.media_ids : (current?.media_id ? [current.media_id] : []);
    const ids = max > 1 ? [...existing] : [];
    saveState.value = 'saving';
    saveError.value = '';

    try {
        await saveAnswer(block, instance);

        for (const file of incoming) {
            if (ids.length >= max) {
                break;
            }

            const signed = await axios.post(`/job/${props.job.id}/photo-upload`, {
                block_id: block.id,
                section_kind: sectionKindFor(block.id),
                equipment_type: instance.equipment_type,
                equipment_id: instance.equipment_id,
                original_name: file.name,
            });
            const blob = await pngBlob(file);
            await putPhoto(signed.data.url, blob, signed.data.headers ?? {});

            if (signed.data.replace || max === 1) {
                existing.forEach((id) => parkPhoto(block, instance, id));
                ids.splice(0, ids.length);
            }

            ids.push(signed.data.media_id);

            rememberPhoto(signed.data.media_id, blob, file.name, signed.data.preview_url, signed.data.photo);
            values[key] = { media_ids: ids.slice(0, max) };
            await saveAnswer(block, instance);
        }
    } catch {
        saveState.value = 'error';
        saveError.value = 'The photo could not be uploaded.';
    }
}

function rememberPhoto(mediaId, blob, name, previewUrl, photo = null) {
    if (photo?.url) {
        photos[mediaId] = photo;

        return;
    }

    if (typeof previewUrl === 'string' && previewUrl !== '') {
        photos[mediaId] = {
            id: mediaId,
            name: name || 'Photo',
            url: previewUrl,
            current_version: 1,
            versions: [{ version: 1, url: previewUrl }],
            edit_url: `/job/${props.job.id}/photo/${mediaId}?v=1`,
        };

        return;
    }

    const localUrl = URL.createObjectURL(blob);
    blobUrls.add(localUrl);
    photos[mediaId] = {
        id: mediaId,
        name: name || 'Photo',
        url: localUrl,
        current_version: 1,
        versions: [{ version: 1, url: localUrl }],
        edit_url: `/job/${props.job.id}/photo/${mediaId}?v=1`,
    };
}

function parkPhoto(block, instance, mediaId) {
    const key = keyFor(block.id, instance.equipment_type, instance.equipment_id);
    const removed = deletedPhotos[key] ?? [];

    if (!removed.includes(mediaId)) {
        deletedPhotos[key] = [...removed, mediaId];
    }
}

function removePhoto(block, instance, mediaId) {
    const key = valueOf(block, instance);
    const current = values[key];
    const existing = Array.isArray(current?.media_ids) ? current.media_ids : (current?.media_id ? [current.media_id] : []);
    values[key] = { media_ids: existing.filter((id) => id !== mediaId) };
    parkPhoto(block, instance, mediaId);
    queueSave(block, instance);
}

function openPhotoEditor(mediaId) {
    if (photos[mediaId]) {
        editingPhoto.value = photos[mediaId];
        versionPhoto.value = null;
        removedChoice.value = null;
    }
}

function openPhotoVersions(mediaId) {
    if (!photos[mediaId]) {
        return;
    }

    versionPhoto.value = photos[mediaId];
    removedChoice.value = null;
    editingPhoto.value = null;
}

function openRemovedPhotos(block, instance) {
    removedChoice.value = { block, instance };
    versionPhoto.value = null;
    editingPhoto.value = null;
}

const versionItems = computed(() => {
    const photo = versionPhoto.value;

    return (photo?.versions ?? []).map((version) => ({
        id: String(version.version),
        url: version.url,
        label: version.version === photo.current_version ? `Version ${version.version} · current` : `Version ${version.version}`,
        current: version.version === photo.current_version,
    }));
});

const removedItems = computed(() => {
    const choice = removedChoice.value;

    if (!choice) {
        return [];
    }

    const key = keyFor(choice.block.id, choice.instance.equipment_type, choice.instance.equipment_id);

    return (deletedPhotos[key] ?? [])
        .map((id) => photos[id])
        .filter((photo) => photo?.url)
        .map((photo) => ({
            id: photo.id,
            url: photo.url,
            label: photo.name || 'Photo',
        }));
});

const removedSelectable = computed(() => {
    const choice = removedChoice.value;

    if (!choice) {
        return false;
    }

    const key = keyFor(choice.block.id, choice.instance.equipment_type, choice.instance.equipment_id);
    const current = values[key];
    const existing = Array.isArray(current?.media_ids) ? current.media_ids : (current?.media_id ? [current.media_id] : []);

    return existing.length < photoLimits(choice.block.config).max;
});

async function savePhotoEdit({ blob, edit }) {
    const mediaId = editingPhoto.value?.id;
    if (!mediaId) {
        return;
    }

    saveState.value = 'saving';
    saveError.value = '';

    try {
        const started = await axios.post(`/job/${props.job.id}/photo-version`, { media_id: mediaId });
        await putPhoto(started.data.url, blob, started.data.headers ?? {});
        const saved = await axios.put(`/job/${props.job.id}/photo-version`, {
            media_id: mediaId,
            version: started.data.version,
            edit,
        });
        photos[mediaId] = saved.data.photo;
        editingPhoto.value = null;
        saveState.value = 'saved';
    } catch {
        saveState.value = 'error';
        saveError.value = 'The photo could not be saved.';
    }
}

async function revertPhotoVersion(mediaId, version) {
    if (!mediaId) {
        return;
    }

    saveState.value = 'saving';
    saveError.value = '';

    try {
        const reverted = await axios.put(`/job/${props.job.id}/photo-revert`, {
            media_id: mediaId,
            version,
        });
        photos[mediaId] = reverted.data.photo;
        versionPhoto.value = null;
        saveState.value = 'saved';
    } catch {
        saveState.value = 'error';
        saveError.value = 'The photo version could not be restored.';
    }
}

function restorePhoto(block, instance, mediaId) {
    const max = photoLimits(block.config).max;
    const key = valueOf(block, instance);
    const current = values[key];
    const existing = Array.isArray(current?.media_ids) ? current.media_ids : (current?.media_id ? [current.media_id] : []);

    if (existing.includes(mediaId) || existing.length >= max) {
        return;
    }

    values[key] = { media_ids: [...existing, mediaId] };
    deletedPhotos[key] = (deletedPhotos[key] ?? []).filter((id) => id !== mediaId);

    if ((deletedPhotos[key] ?? []).length === 0) {
        removedChoice.value = null;
    }

    queueSave(block, instance);
}

onBeforeUnmount(() => {
    blobUrls.forEach((url) => URL.revokeObjectURL(url));
    blobUrls.clear();
    flushSaves().catch(() => {});
});
</script>

<template>
    <div>
        <AppLayout title="Fill job">
            <Head :title="`Fill ${job.name}`" />
            <div class="mx-auto flex max-w-3xl flex-col gap-4 p-6">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <Button type="button" variant="outline" size="sm" @click="finishFill">Back</Button>
                        <h1 class="text-xl font-semibold">{{ job.name }}</h1>
                    </div>
                    <p v-if="saveState === 'saving'" class="text-muted-foreground text-sm">Saving…</p>
                    <p v-else-if="saveState === 'saved'" class="text-muted-foreground text-sm">Saved</p>
                    <p v-else-if="saveState === 'error'" class="text-sm text-red-600">{{ saveError }}</p>
                </div>
                <div v-if="tasks.length > 1" class="flex flex-wrap gap-2">
                    <Button
                        v-for="task in tasks"
                        :key="task.id"
                        type="button"
                        size="sm"
                        :variant="task.id === activeTaskId ? 'default' : 'outline'"
                        @click="router.visit(`/job/${job.id}/fill?task=${task.id}`)"
                    >
                        {{ task.name }}
                    </Button>
                </div>
                <FormPageWalker
                    :sections="sections"
                    :values="values"
                    :comments="comments"
                    :units="units"
                    :photos="photos"
                    :deleted-photos="deletedPhotos"
                    empty-message="This job has no pages to fill."
                    @upload="({ block, instance, files }) => upload(block, instance, files)"
                    @change="({ block, instance }) => queueSave(block, instance)"
                    @remove="({ block, instance, mediaId }) => removePhoto(block, instance, mediaId)"
                    @restore="({ block, instance, mediaId }) => restorePhoto(block, instance, mediaId)"
                    @edit="({ mediaId }) => openPhotoEditor(mediaId)"
                    @versions="({ mediaId }) => openPhotoVersions(mediaId)"
                    @removed="({ block, instance }) => openRemovedPhotos(block, instance)"
                    @complete="completeFill"
                />
            </div>
        </AppLayout>
        <PhotoEditor
            v-if="editingPhoto"
            :photo="editingPhoto"
            @cancel="editingPhoto = null"
            @save="savePhotoEdit"
        />
        <PhotoChoice
            v-if="versionPhoto"
            title="Previous versions"
            :items="versionItems"
            @close="versionPhoto = null"
            @select="revertPhotoVersion(versionPhoto.id, Number($event))"
        />
        <PhotoChoice
            v-if="removedChoice"
            title="Removed photos"
            :items="removedItems"
            :selectable="removedSelectable"
            :hint="removedSelectable ? '' : 'Remove a current photo before restoring one.'"
            @close="removedChoice = null"
            @select="restorePhoto(removedChoice.block, removedChoice.instance, $event)"
        />
    </div>
</template>
