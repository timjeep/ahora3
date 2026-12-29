<script setup lang="ts">
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { wTrans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const emit = defineEmits<{
    success: [];
}>();

const unsupported = wTrans('settings.passkeys_unsupported');
const addPasskey = wTrans('settings.add_passkey');
const passkeyName = wTrans('settings.passkey_name');
const passkeyNamePlaceholder = wTrans('settings.passkey_name_placeholder');
const passkeyNameHelp = wTrans('settings.passkey_name_help');
const registering = wTrans('settings.passkey_registering');
const registerPasskey = wTrans('settings.register_passkey');
const cancelLabel = wTrans('button.cancel');

const getDefaultPasskeyName = () => {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' on ') || '';
};

const name = ref(getDefaultPasskeyName());
const showForm = ref(false);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        name.value = '';
        showForm.value = false;
        emit('success');
    },
});

const handleSubmit = async (event: Event) => {
    event.preventDefault();

    if (!name.value.trim()) {
        return;
    }

    await register(name.value);
};

const handleCancel = () => {
    showForm.value = false;
    name.value = getDefaultPasskeyName();
};
</script>

<template>
    <div v-if="!isSupported" class="text-sm text-muted-foreground">
        {{ unsupported }}
    </div>

    <Button
        v-else-if="!showForm"
        variant="outline"
        data-test="add-passkey-button"
        @click="showForm = true"
    >
        {{ addPasskey }}
    </Button>

    <form
        v-else
        class="space-y-4 rounded-lg border border-border bg-muted/50 p-4"
        @submit="handleSubmit"
    >
        <div class="grid gap-2">
            <Label for="passkey-name">{{ passkeyName }}</Label>
            <Input
                id="passkey-name"
                v-model="name"
                type="text"
                :placeholder="passkeyNamePlaceholder"
                class="mt-1 block w-full border-foreground/20"
                autofocus
            />
            <p class="text-xs text-muted-foreground">
                {{ passkeyNameHelp }}
            </p>
        </div>

        <InputError v-if="error" :message="error" />

        <div class="flex gap-2">
            <Button type="submit" :disabled="isLoading || !name.trim()">
                {{ isLoading ? registering : registerPasskey }}
            </Button>
            <Button type="button" variant="ghost" @click="handleCancel">
                {{ cancelLabel }}
            </Button>
        </div>
    </form>
</template>
