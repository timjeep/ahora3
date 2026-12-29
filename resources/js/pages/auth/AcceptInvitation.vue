<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    invitation: { type: Object, required: true },
    token: { type: String, required: true },
});

const form = useForm({
    name: '',
    password: '',
    password_confirmation: '',
});

const pageTitle = wTrans('auth.accept_invitation');
const title = wTrans('auth.join_organization');
const description = wTrans('auth.invited_to', {
    invitable: props.invitation.invitable ?? '',
});
const nameLabel = wTrans('auth.name');
const passwordLabel = wTrans('auth.password_label');
const confirmPassword = wTrans('auth.confirm_password');

function submit() {
    form.post(`/invitation/${props.token}/accept`);
}
</script>

<template>
    <Head :title="pageTitle" />
    <AuthCardLayout :title="title" :description="description">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <p class="text-sm">{{ invitation.email }}</p>
            <div>
                <Label for="name">{{ nameLabel }}</Label>
                <Input id="name" v-model="form.name" />
                <p v-if="form.errors.name" class="text-destructive text-sm">{{ form.errors.name }}</p>
            </div>
            <div>
                <Label for="password">{{ passwordLabel }}</Label>
                <Input id="password" v-model="form.password" type="password" />
            </div>
            <div>
                <Label for="password_confirmation">{{ confirmPassword }}</Label>
                <Input id="password_confirmation" v-model="form.password_confirmation" type="password" />
                <p v-if="form.errors.password" class="text-destructive text-sm">{{ form.errors.password }}</p>
            </div>
            <Button type="submit" :disabled="form.processing">{{ pageTitle }}</Button>
        </form>
    </AuthCardLayout>
</template>
