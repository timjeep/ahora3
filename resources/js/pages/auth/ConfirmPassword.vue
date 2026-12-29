<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineProps<{
    canUsePasskeys?: boolean;
}>();

const pageTitle = wTrans('auth.confirm_password');
const title = wTrans('auth.confirm_password_title');
const description = wTrans('auth.confirm_password_description');
const passwordLabel = wTrans('auth.password_label');
const confirmButton = wTrans('auth.confirm_password_button');
const confirmWithPasskey = wTrans('auth.confirm_with_passkey');
const passkeyConfirming = wTrans('auth.passkey_confirming');
const orConfirmWithPassword = wTrans('auth.or_confirm_with_password');
</script>

<template>
    <Head :title="pageTitle" />

    <AuthCardLayout :title="title" :description="description">
    <PasskeyVerify
        v-if="canUsePasskeys"
        :routes="{
            options: confirmOptions(),
            submit: confirmStore(),
        }"
        :label="confirmWithPasskey"
        :loading-label="passkeyConfirming"
        :separator="orConfirmWithPassword"
    />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
    >
        <div class="space-y-6">
            <div class="grid gap-2">
                <Label htmlFor="password">{{ passwordLabel }}</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                    autofocus
                />

                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center">
                <Button
                    class="w-full"
                    :disabled="processing"
                    data-test="confirm-password-button"
                >
                    <Spinner v-if="processing" />
                    {{ confirmButton }}
                </Button>
            </div>
        </div>
    </Form>
    </AuthCardLayout>
</template>
