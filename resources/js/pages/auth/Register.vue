<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

const pageTitle = wTrans('auth.register');
const title = wTrans('auth.register_title');
const description = wTrans('auth.register_description');
const nameLabel = wTrans('auth.name');
const namePlaceholder = wTrans('auth.full_name_placeholder');
const emailLabel = wTrans('auth.email_address');
const passwordLabel = wTrans('auth.password_label');
const confirmPassword = wTrans('auth.confirm_password');
const createAccount = wTrans('auth.create_account');
const alreadyHaveAccount = wTrans('auth.already_have_account');
const logIn = wTrans('auth.log_in');
</script>

<template>
    <Head :title="pageTitle" />

    <AuthCardLayout :title="title" :description="description">
    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">{{ nameLabel }}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    :placeholder="namePlaceholder"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ emailLabel }}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">{{ passwordLabel }}</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    :placeholder="passwordLabel"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">{{ confirmPassword }}</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    :placeholder="confirmPassword"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                tabindex="5"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                {{ createAccount }}
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            {{ alreadyHaveAccount }}
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="6"
                >{{ logIn }}</TextLink
            >
        </div>
    </Form>
    </AuthCardLayout>
</template>
