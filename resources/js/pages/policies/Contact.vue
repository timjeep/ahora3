<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import { computed, onMounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { save } from '@/routes/policies/contact';

const props = defineProps<{
    sent: boolean;
    recaptchaSiteKey?: string | null;
}>();

const page = usePage();
const user = computed(() => page.props.auth?.user);
const title = wTrans('contact.title');
const intro = wTrans('contact.intro');
const nameLabel = wTrans('contact.name');
const emailLabel = wTrans('contact.email');
const subjectLabel = wTrans('contact.subject');
const detailsLabel = wTrans('contact.details');
const submitLabel = wTrans('contact.submit');
const sentLabel = wTrans('contact.sent');
const noticeBefore = wTrans('contact.notice_before');
const noticeAnd = wTrans('contact.notice_and');
const noticeAfter = wTrans('contact.notice_after');
const privacyLabel = wTrans('contact.privacy');
const termsLabel = wTrans('contact.terms');
const unavailableLabel = wTrans('contact.unavailable');
const sendingAs = wTrans('contact.sending_as', {
    name: page.props.auth?.user?.name ?? '',
    email: page.props.auth?.user?.email ?? '',
});
const submitting = ref(false);

const form = useForm({
    name: '',
    email: '',
    subject: '',
    details: '',
    grecaptcha_response: '',
});

let recaptchaReady: Promise<void> | null = null;

function ensureRecaptcha(siteKey: string): Promise<void> {
    if (window.grecaptcha?.enterprise) {
        return Promise.resolve();
    }

    recaptchaReady ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/enterprise.js?render=${encodeURIComponent(siteKey)}`;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('recaptcha'));
        document.head.appendChild(script);
    });

    return recaptchaReady;
}

function executeRecaptcha(siteKey: string): Promise<string> {
    return ensureRecaptcha(siteKey).then(
        () =>
            new Promise((resolve, reject) => {
                const enterprise = window.grecaptcha?.enterprise;

                if (!enterprise) {
                    reject(new Error('recaptcha'));

                    return;
                }

                enterprise.ready(() => {
                    enterprise.execute(siteKey, { action: 'contact' }).then(resolve).catch(reject);
                });
            }),
    );
}

function submit(): void {
    const siteKey = props.recaptchaSiteKey;

    if (!siteKey) {
        form.setError('grecaptcha_response', unavailableLabel.value);

        return;
    }

    form.clearErrors('grecaptcha_response');
    submitting.value = true;

    executeRecaptcha(siteKey)
        .then((token) => {
            form.grecaptcha_response = token;
            form.post(save.url(), {
                preserveScroll: true,
                onFinish: () => {
                    submitting.value = false;
                },
            });
        })
        .catch(() => {
            submitting.value = false;
            form.setError('grecaptcha_response', unavailableLabel.value);
        });
}

onMounted(() => {
    if (props.recaptchaSiteKey) {
        void ensureRecaptcha(props.recaptchaSiteKey);
    }
});

declare global {
    interface Window {
        grecaptcha?: {
            enterprise?: {
                ready: (callback: () => void) => void;
                execute: (siteKey: string, options: { action: string }) => Promise<string>;
            };
        };
    }
}
</script>

<template>
    <AppLayout :title="title">
        <Head :title="title" />
        <main class="mx-auto flex max-w-xl flex-col gap-6 p-8">
            <div class="space-y-1">
                <h1 class="text-2xl font-semibold">{{ title }}</h1>
                <p class="text-muted-foreground text-sm">{{ intro }}</p>
            </div>

            <p v-if="sent" class="text-sm">{{ sentLabel }}</p>

            <form v-else class="flex flex-col gap-4" @submit.prevent="submit">
                <p v-if="user" class="text-muted-foreground text-sm">{{ sendingAs }}</p>

                <template v-else>
                    <div class="grid gap-2">
                        <Label for="name">{{ nameLabel }}</Label>
                        <Input id="name" v-model="form.name" type="text" name="name" required autocomplete="name" />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="email">{{ emailLabel }}</Label>
                        <Input id="email" v-model="form.email" type="email" name="email" required autocomplete="email" />
                        <InputError :message="form.errors.email" />
                    </div>
                </template>

                <div class="grid gap-2">
                    <Label for="subject">{{ subjectLabel }}</Label>
                    <Input id="subject" v-model="form.subject" type="text" name="subject" required />
                    <InputError :message="form.errors.subject" />
                </div>

                <div class="grid gap-2">
                    <Label for="details">{{ detailsLabel }}</Label>
                    <textarea
                        id="details"
                        v-model="form.details"
                        name="details"
                        required
                        rows="6"
                        class="border-input bg-background placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 min-h-32 w-full rounded-md border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px]"
                    />
                    <InputError :message="form.errors.details" />
                </div>

                <p class="text-muted-foreground text-sm">
                    {{ noticeBefore }}
                    <a href="https://policies.google.com/privacy" class="underline" target="_blank" rel="noopener noreferrer">{{ privacyLabel }}</a>
                    {{ noticeAnd }}
                    <a href="https://policies.google.com/terms" class="underline" target="_blank" rel="noopener noreferrer">{{ termsLabel }}</a>
                    {{ noticeAfter }}
                </p>
                <InputError :message="form.errors.grecaptcha_response" />

                <div>
                    <Button type="submit" variant="save" :disabled="submitting || form.processing || !recaptchaSiteKey">{{ submitLabel }}</Button>
                </div>
            </form>
        </main>
    </AppLayout>
</template>
