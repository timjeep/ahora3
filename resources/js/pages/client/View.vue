<script setup>
import OrganizationSummary from '@/components/OrganizationSummary.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import client from '@/routes/client';

defineProps({
    organization: { type: Object, required: true },
    logoUrl: { type: String, default: '' },
    iconUrl: { type: String, default: '' },
    canEdit: { type: Boolean, default: false },
});
</script>

<template>
    <AppLayout title="Organization">
        <OrganizationSummary
            :organization="organization"
            :logo-url="logoUrl || ''"
            :icon-url="iconUrl || ''"
            :can-edit="canEdit"
            :edit-url="client.edit.url()"
            :back-url="client.dashboard.url()"
        />
    </AppLayout>
</template>
