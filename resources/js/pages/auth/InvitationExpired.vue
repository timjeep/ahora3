<script setup>
import { Head } from '@inertiajs/vue3';
import { wTrans } from 'laravel-vue-i18n';
import AuthCardLayout from '@/layouts/auth/AuthCardLayout.vue';

const title = wTrans('auth.invitation_expired');
const description = wTrans('auth.invitation_expired_message');
</script>

<template>
    <Head :title="title" />
    <AuthCardLayout :title="title" :description="description" />
</template>
