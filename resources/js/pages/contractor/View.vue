<script setup>
import OrganizationSummary from '@/components/OrganizationSummary.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import contractor from '@/routes/contractor';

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
            :edit-url="contractor.edit.url()"
            :back-url="contractor.dashboard.url()"
        />
    </AppLayout>
</template>
