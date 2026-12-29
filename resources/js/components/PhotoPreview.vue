<script setup lang="ts">
import { History, Pencil, RotateCcw, X } from 'lucide-vue-next';

import { photoTileClass } from '@/lib/photos';

type PreviewPhoto = {
    id: string;
    name?: string | null;
    url: string;
    current_version?: number;
    versions?: { version: number; url: string }[];
};

const props = withDefaults(defineProps<{
    photos?: PreviewPhoto[];
    removable?: boolean;
    restorable?: boolean;
    canRestore?: boolean;
    editable?: boolean;
    orientation?: string;
}>(), {
    photos: () => [],
    removable: false,
    restorable: false,
    canRestore: false,
    editable: false,
    orientation: 'landscape',
});

const emit = defineEmits<{
    remove: [id: string];
    restore: [id: string];
    edit: [id: string];
    versions: [id: string];
}>();

function canRevert(photo: PreviewPhoto): boolean {
    return props.editable && (photo.versions?.length ?? 0) > 1;
}
</script>

<template>
    <div class="contents">
        <div
            v-for="photo in photos"
            :key="photo.id"
            class="bg-muted relative shrink-0 overflow-hidden rounded-md border"
            :class="[photoTileClass(props.orientation), restorable ? 'opacity-60' : '']"
        >
            <img
                :src="photo.url"
                :alt="photo.name || 'Photo preview'"
                class="h-full w-full object-cover"
            />
            <button
                v-if="removable"
                type="button"
                class="bg-background/90 text-foreground absolute top-1 right-1 rounded-full p-1 shadow-sm"
                :aria-label="`Remove ${photo.name || 'photo'}`"
                @click="emit('remove', photo.id)"
            >
                <X class="size-4" />
            </button>
            <button
                v-else-if="restorable && canRestore"
                type="button"
                class="bg-background/90 text-foreground absolute top-1 right-1 rounded-full p-1 shadow-sm"
                :aria-label="`Restore ${photo.name || 'photo'}`"
                @click="emit('restore', photo.id)"
            >
                <RotateCcw class="size-4" />
            </button>
            <button
                v-if="editable"
                type="button"
                class="bg-background/90 text-foreground absolute bottom-1 left-1 rounded-full p-1 shadow-sm"
                :aria-label="`Edit ${photo.name || 'photo'}`"
                @click="emit('edit', photo.id)"
            >
                <Pencil class="size-4" />
            </button>
            <button
                v-if="canRevert(photo)"
                type="button"
                class="bg-background/90 text-foreground absolute right-1 bottom-1 rounded-full p-1 shadow-sm"
                :aria-label="`Previous versions of ${photo.name || 'photo'}`"
                @click="emit('versions', photo.id)"
            >
                <History class="size-4" />
            </button>
        </div>
    </div>
</template>
