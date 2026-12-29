<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';

import { Button } from '@/components/ui/button';
import { coverCrop, orientPhotoFile, photoAspect, photoGuideClass, photoTileClass } from '@/lib/photos';

const props = defineProps({
    disabled: { type: Boolean, default: false },
    multiple: { type: Boolean, default: false },
    orientation: { type: String, default: 'landscape' },
});

const emit = defineEmits(['files']);

const dragging = ref(false);
const streaming = ref(false);
const library = ref(null);
const cameraInput = ref(null);
const video = ref(null);
let stream = null;

const portrait = computed(() => props.orientation === 'portrait');

async function emitFiles(list) {
    const incoming = Array.from(list ?? []).filter((file) => file.type.startsWith('image/'));

    if (incoming.length === 0) {
        return;
    }

    const files = [];

    for (const file of incoming) {
        try {
            files.push(await orientPhotoFile(file, props.orientation));
        } catch {
            files.push(file);
        }
    }

    emit('files', files);
}

function onBrowse(event) {
    emitFiles(event.target.files);
    event.target.value = '';
}

function onDrop(event) {
    dragging.value = false;

    if (props.disabled) {
        return;
    }

    emitFiles(event.dataTransfer?.files);
}

function stopCamera() {
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    streaming.value = false;

    if (video.value) {
        video.value.srcObject = null;
    }

    screen.orientation?.unlock?.();
}

function useNativeCamera() {
    cameraInput.value?.click();
}

async function lockOrientation() {
    try {
        await screen.orientation?.lock?.(portrait.value ? 'portrait' : 'landscape');
    } catch {
        // Some browsers only allow orientation lock in fullscreen.
    }
}

async function takePhoto() {
    if (props.disabled) {
        return;
    }

    if (!navigator.mediaDevices?.getUserMedia) {
        useNativeCamera();

        return;
    }

    try {
        stopCamera();
        stream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: portrait.value ? 1080 : 1920 },
                height: { ideal: portrait.value ? 1920 : 1080 },
            },
        });
        streaming.value = true;
        await nextTick();
        await lockOrientation();

        if (!video.value) {
            return;
        }

        video.value.srcObject = stream;
        await video.value.play();
    } catch {
        stopCamera();
        useNativeCamera();
    }
}

function snap() {
    const source = video.value;

    if (!source?.videoWidth) {
        return;
    }

    const crop = coverCrop(source.videoWidth, source.videoHeight, photoAspect(props.orientation));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(crop.sw));
    canvas.height = Math.max(1, Math.round(crop.sh));
    canvas.getContext('2d')?.drawImage(source, crop.sx, crop.sy, crop.sw, crop.sh, 0, 0, canvas.width, canvas.height);
    canvas.toBlob((blob) => {
        if (!blob) {
            return;
        }

        emit('files', [new File([blob], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' })]);
        stopCamera();
    }, 'image/jpeg', 0.92);
}

onBeforeUnmount(stopCamera);
</script>

<template>
    <div :class="streaming ? 'w-full' : 'contents'">
        <div v-if="streaming" class="flex w-full flex-col gap-2">
            <div
                class="relative w-full overflow-hidden rounded-md bg-black"
                :class="portrait ? 'aspect-[3/4]' : 'aspect-video'"
            >
                <video
                    ref="video"
                    autoplay
                    playsinline
                    muted
                    class="h-full w-full object-cover"
                />
                <div
                    class="pointer-events-none absolute border-2 border-white shadow-[0_0_0_9999px_rgba(0,0,0,0.4)]"
                    :class="photoGuideClass(orientation)"
                />
                <p class="pointer-events-none absolute inset-x-0 bottom-2 text-center text-xs text-white">
                    Keep what matters inside the square
                </p>
            </div>
            <p class="text-muted-foreground text-xs">
                {{ portrait ? 'Portrait' : 'Landscape' }} photo. The square is the safe area for the subject.
            </p>
            <div class="flex gap-2">
                <Button type="button" @click="snap">Capture</Button>
                <Button type="button" variant="outline" @click="stopCamera">Cancel</Button>
            </div>
        </div>
        <div
            v-else
            class="flex shrink-0 flex-col items-center justify-center gap-1 rounded-md border border-dashed px-2 text-center transition-colors"
            :class="[
                photoTileClass(orientation),
                dragging ? 'border-primary bg-primary/5' : 'border-input bg-muted/30',
                disabled ? 'opacity-60' : '',
            ]"
            @dragover.prevent="dragging = !disabled"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <Button type="button" size="sm" class="h-7 px-2 text-xs" :disabled="disabled" @click="takePhoto">Take photo</Button>
            <Button type="button" size="sm" variant="outline" class="h-7 px-2 text-xs" :disabled="disabled" @click="library?.click()">Choose file</Button>
        </div>
        <input
            ref="library"
            class="hidden"
            type="file"
            accept="image/*"
            :multiple="multiple"
            :disabled="disabled"
            @change="onBrowse"
        />
        <input
            ref="cameraInput"
            class="hidden"
            type="file"
            accept="image/*"
            capture="environment"
            :disabled="disabled"
            @change="onBrowse"
        />
    </div>
</template>
