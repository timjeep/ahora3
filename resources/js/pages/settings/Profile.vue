<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
};

defineProps<Props>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const title = wTrans('settings.profile_title');
const profileInformation = wTrans('settings.profile_information');
const profileDescription = wTrans('settings.profile_description');
const nameLabel = wTrans('auth.name');
const namePlaceholder = wTrans('auth.full_name_placeholder');
const emailLabel = wTrans('auth.email_address');
const emailUnverified = wTrans('settings.email_unverified');
const resendVerification = wTrans('settings.resend_verification');
const verificationSent = wTrans('settings.verification_sent');
const saveLabel = wTrans('button.save');

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: wTrans('settings.profile_title').value,
                href: edit(),
            },
        ],
    }),
});
</script>

<template>
    <Head :title="title" />

    <h1 class="sr-only">{{ title }}</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="profileInformation"
            :description="profileDescription"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">{{ nameLabel }}</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    :placeholder="namePlaceholder"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ emailLabel }}</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    :placeholder="emailLabel"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div v-if="mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    {{ emailUnverified }}
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        {{ resendVerification }}
                    </Link>
                </p>

                <div
                    v-if="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    {{ verificationSent }}
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button">{{ saveLabel }}</Button>
            </div>
        </Form>
    </div>

    <DeleteUser />
</template>
