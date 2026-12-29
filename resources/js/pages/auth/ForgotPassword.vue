<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineProps<{
    status?: string;
}>();

const pageTitle = wTrans('auth.forgot_password_title');
const description = wTrans('auth.forgot_password_description');
const emailLabel = wTrans('auth.email_address');
const submitLabel = wTrans('auth.email_password_reset_link');
const orReturnTo = wTrans('auth.or_return_to');
const logIn = wTrans('auth.log_in');
</script>

<template>
    <Head :title="pageTitle" />

    <AuthCardLayout :title="pageTitle" :description="description">
    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div class="grid gap-2">
                <Label for="email">{{ emailLabel }}</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    autofocus
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="my-6 flex items-center justify-start">
                <Button
                    class="w-full"
                    :disabled="processing"
                    data-test="email-password-reset-link-button"
                >
                    <Spinner v-if="processing" />
                    {{ submitLabel }}
                </Button>
            </div>
        </Form>

        <div class="space-x-1 text-center text-sm text-muted-foreground">
            <span>{{ orReturnTo }}</span>
            <TextLink :href="login()">{{ logIn }}</TextLink>
            </div>
        </div>
    </AuthCardLayout>
</template>
