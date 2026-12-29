<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineProps<{
    status?: string;
}>();

const pageTitle = wTrans('auth.email_verification');
const title = wTrans('auth.verify_email_title');
const description = wTrans('auth.verify_email_description');
const linkSent = wTrans('auth.verification_link_sent');
const resend = wTrans('auth.resend_verification_email');
const logOut = wTrans('auth.log_out');
</script>

<template>
    <AuthCardLayout :title="title" :description="description">
    <Head :title="pageTitle" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ linkSent }}
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            {{ resend }}
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            {{ logOut }}
        </TextLink>
    </Form>
    </AuthCardLayout>
</template>
