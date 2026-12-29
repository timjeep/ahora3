<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

import { Button } from '@/components/ui/button';

type Arrow = {
    id: string;
    x1: number;
    y1: number;
    x2: number;
    y2: number;
    color: string;
};

type EditPhoto = {
    id: string;
    name?: string | null;
    url: string;
    edit_url?: string;
};

const props = defineProps<{
    photo: EditPhoto;
}>();

const emit = defineEmits<{
    cancel: [];
    save: [payload: { blob: Blob; edit: { arrows: Omit<Arrow, 'id'>[] } }];
}>();

const colors = ['#ef4444', '#facc15', '#22c55e', '#38bdf8', '#ffffff', '#111827'];
const color = ref(colors[0]);
const arrows = ref<Arrow[]>([]);
const selectedId = ref<string | null>(null);
const placing = ref(false);
const saving = ref(false);
const ready = ref(false);
const error = ref('');
const canvasRef = ref<HTMLCanvasElement | null>(null);
const stageRef = ref<HTMLDivElement | null>(null);

let image: HTMLImageElement | null = null;
let objectUrl: string | null = null;
let drag: { kind: 'place' | 'move'; id: string; dx: number; dy: number } | null = null;

function canvasPoint(event: PointerEvent): { x: number; y: number } | null {
    const canvas = canvasRef.value;
    if (!canvas || !image) {
        return null;
    }

    const rect = canvas.getBoundingClientRect();
    const x = ((event.clientX - rect.left) / rect.width) * image.naturalWidth;
    const y = ((event.clientY - rect.top) / rect.height) * image.naturalHeight;

    return { x, y };
}

function distanceToArrow(arrow: Arrow, x: number, y: number): number {
    const dx = arrow.x2 - arrow.x1;
    const dy = arrow.y2 - arrow.y1;
    const length = Math.hypot(dx, dy) || 1;
    const t = Math.max(0, Math.min(1, ((x - arrow.x1) * dx + (y - arrow.y1) * dy) / (length * length)));

    return Math.hypot(x - (arrow.x1 + t * dx), y - (arrow.y1 + t * dy));
}

function hitArrow(x: number, y: number): Arrow | null {
    const threshold = image ? Math.max(18, image.naturalWidth * 0.02) : 18;
    let found: Arrow | null = null;
    let best = threshold;

    arrows.value.forEach((arrow) => {
        const distance = distanceToArrow(arrow, x, y);
        if (distance <= best) {
            best = distance;
            found = arrow;
        }
    });

    return found;
}

function drawArrow(ctx: CanvasRenderingContext2D, arrow: Arrow, selected: boolean): void {
    const dx = arrow.x2 - arrow.x1;
    const dy = arrow.y2 - arrow.y1;
    const length = Math.hypot(dx, dy) || 1;
    const head = Math.max(16, length * 0.18);
    const angle = Math.atan2(dy, dx);

    ctx.save();
    ctx.strokeStyle = arrow.color;
    ctx.fillStyle = arrow.color;
    ctx.lineWidth = selected ? 8 : 6;
    ctx.lineCap = 'round';
    ctx.beginPath();
    ctx.moveTo(arrow.x1, arrow.y1);
    ctx.lineTo(arrow.x2, arrow.y2);
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(arrow.x2, arrow.y2);
    ctx.lineTo(arrow.x2 - head * Math.cos(angle - Math.PI / 7), arrow.y2 - head * Math.sin(angle - Math.PI / 7));
    ctx.lineTo(arrow.x2 - head * Math.cos(angle + Math.PI / 7), arrow.y2 - head * Math.sin(angle + Math.PI / 7));
    ctx.closePath();
    ctx.fill();
    ctx.restore();
}

function paint(): void {
    const canvas = canvasRef.value;
    const stage = stageRef.value;
    if (!canvas || !stage || !image) {
        return;
    }

    const maxWidth = Math.max(1, stage.clientWidth);
    const maxHeight = Math.max(1, stage.clientHeight);
    const scale = Math.min(maxWidth / image.naturalWidth, maxHeight / image.naturalHeight);
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;
    canvas.style.width = `${Math.max(1, Math.round(image.naturalWidth * scale))}px`;
    canvas.style.height = `${Math.max(1, Math.round(image.naturalHeight * scale))}px`;

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(image, 0, 0);
    arrows.value.forEach((arrow) => drawArrow(ctx, arrow, arrow.id === selectedId.value));
}

function onPointerDown(event: PointerEvent): void {
    const point = canvasPoint(event);
    if (!point) {
        return;
    }

    (event.currentTarget as HTMLCanvasElement).setPointerCapture(event.pointerId);

    if (placing.value) {
        const arrow: Arrow = {
            id: crypto.randomUUID(),
            x1: point.x,
            y1: point.y,
            x2: point.x,
            y2: point.y,
            color: color.value,
        };
        arrows.value = [...arrows.value, arrow];
        selectedId.value = arrow.id;
        drag = { kind: 'place', id: arrow.id, dx: 0, dy: 0 };
        paint();

        return;
    }

    const hit = hitArrow(point.x, point.y);
    selectedId.value = hit?.id ?? null;
    if (hit) {
        drag = { kind: 'move', id: hit.id, dx: point.x - hit.x1, dy: point.y - hit.y1 };
    }
    paint();
}

function onPointerMove(event: PointerEvent): void {
    if (!drag) {
        return;
    }

    const point = canvasPoint(event);
    if (!point) {
        return;
    }

    arrows.value = arrows.value.map((arrow) => {
        if (arrow.id !== drag?.id) {
            return arrow;
        }

        if (drag.kind === 'place') {
            return { ...arrow, x2: point.x, y2: point.y, color: color.value };
        }

        const width = arrow.x2 - arrow.x1;
        const height = arrow.y2 - arrow.y1;
        const x1 = point.x - drag.dx;
        const y1 = point.y - drag.dy;

        return { ...arrow, x1, y1, x2: x1 + width, y2: y1 + height };
    });
    paint();
}

function onPointerUp(): void {
    if (drag?.kind === 'place') {
        placing.value = false;
    }
    drag = null;
}

function startArrow(): void {
    placing.value = true;
    selectedId.value = null;
}

function chooseColor(next: string): void {
    color.value = next;
    if (!selectedId.value) {
        return;
    }

    arrows.value = arrows.value.map((arrow) => (arrow.id === selectedId.value ? { ...arrow, color: next } : arrow));
    paint();
}

async function save(): Promise<void> {
    if (!image) {
        return;
    }

    saving.value = true;
    error.value = '';

    try {
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            throw new Error('Could not save the photo.');
        }

        ctx.drawImage(image, 0, 0);
        arrows.value.forEach((arrow) => drawArrow(ctx, arrow, false));

        const blob = await new Promise<Blob>((resolve, reject) => {
            canvas.toBlob((next) => {
                if (!next) {
                    reject(new Error('Could not save the photo.'));

                    return;
                }

                resolve(next);
            }, 'image/png');
        });

        emit('save', {
            blob,
            edit: {
                arrows: arrows.value.map(({ color: arrowColor, x1, y1, x2, y2 }) => ({
                    color: arrowColor,
                    x1,
                    y1,
                    x2,
                    y2,
                })),
            },
        });
        saving.value = false;
    } catch {
        error.value = 'The photo could not be saved.';
        saving.value = false;
    }
}

onMounted(async () => {
    try {
        const source = props.photo.edit_url || props.photo.url;
        const response = await fetch(source, { credentials: 'same-origin' });
        if (!response.ok) {
            throw new Error('Could not open the photo.');
        }

        const blob = await response.blob();
        objectUrl = URL.createObjectURL(blob);
        image = new Image();
        image.src = objectUrl;
        await image.decode();
        ready.value = true;
        paint();
        window.addEventListener('resize', paint);
    } catch {
        error.value = 'The photo could not be opened.';
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', paint);
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
    }
});
</script>

<template>
    <div class="fixed inset-0 z-50 flex flex-col bg-black text-white">
        <div class="flex flex-wrap items-center gap-2 border-b border-white/10 p-3">
            <Button type="button" size="sm" :variant="placing ? 'default' : 'outline'" @click="startArrow">
                Add arrow
            </Button>
            <div class="flex items-center gap-1">
                <button
                    v-for="swatch in colors"
                    :key="swatch"
                    type="button"
                    class="size-7 rounded-full border border-white/40"
                    :class="color === swatch ? 'ring-2 ring-white' : ''"
                    :style="{ backgroundColor: swatch }"
                    :aria-label="`Arrow color ${swatch}`"
                    @click="chooseColor(swatch)"
                />
            </div>
            <p class="text-sm text-white/70">
                {{ placing ? 'Drag on the photo to place the arrow.' : 'Drag an arrow to move it.' }}
            </p>
            <div class="ml-auto flex gap-2">
                <Button type="button" size="sm" variant="cancel" :disabled="saving" @click="emit('cancel')">
                    Cancel
                </Button>
                <Button type="button" size="sm" variant="save" :disabled="saving || !ready" @click="save">
                    Save
                </Button>
            </div>
        </div>
        <p v-if="error" class="px-3 py-2 text-sm text-red-300">{{ error }}</p>
        <div ref="stageRef" class="flex min-h-0 flex-1 items-center justify-center p-4">
            <canvas
                ref="canvasRef"
                class="max-h-full max-w-full touch-none"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp"
                @pointercancel="onPointerUp"
            />
        </div>
    </div>
</template>
