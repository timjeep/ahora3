<script setup>
import IconDropzone from '@/components/IconDropzone.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/ui/label/Label.vue';

defineProps({
    logo: { type: File, default: null },
    icon: { type: File, default: null },
    removeLogo: { type: Boolean, default: false },
    removeIcon: { type: Boolean, default: false },
    logoUrl: { type: String, default: '' },
    iconUrl: { type: String, default: '' },
    logoError: { type: String, default: '' },
    iconError: { type: String, default: '' },
});

const emit = defineEmits(['update:logo', 'update:icon', 'update:removeLogo', 'update:removeIcon']);

function chooseLogo(file) {
    emit('update:logo', file);
    if (file) {
        emit('update:removeLogo', false);
    }
}

function clearLogo() {
    emit('update:logo', null);
    emit('update:removeLogo', true);
}

function chooseIcon(file) {
    emit('update:icon', file);
    if (file) {
        emit('update:removeIcon', false);
    }
}

function clearIcon() {
    emit('update:icon', null);
    emit('update:removeIcon', true);
}
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <InputLabel for="logo">Logo</InputLabel>
            <IconDropzone
                class="mt-1"
                :model-value="logo"
                :current-url="removeLogo ? '' : logoUrl"
                prompt="Drag a logo here, or click to browse."
                hint="Preferred size 800 × 200. PNG, JPG, or WebP. Maximum 2 MB."
                remove-label="Remove logo"
                alt="Logo preview"
                preview-class="aspect-[4/1] w-full"
                @update:model-value="chooseLogo"
                @remove="clearLogo"
            />
            <InputError class="mt-2" :message="logoError" />
        </div>
        <div>
            <InputLabel for="icon">Icon</InputLabel>
            <IconDropzone
                class="mt-1"
                :model-value="icon"
                :current-url="removeIcon ? '' : iconUrl"
                prompt="Drag an icon here, or click to browse."
                hint="Preferred size 512 × 512. PNG, JPG, or WebP. Maximum 2 MB."
                remove-label="Remove icon"
                alt="Icon preview"
                preview-class="aspect-square size-16"
                @update:model-value="chooseIcon"
                @remove="clearIcon"
            />
            <InputError class="mt-2" :message="iconError" />
        </div>
    </div>
</template>
