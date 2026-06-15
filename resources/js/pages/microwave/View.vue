<script setup>
import { Link } from '@inertiajs/vue3';
import { Pencil, SkipBack } from 'lucide-vue-next';
import { computed } from 'vue';

import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import microwaveRoutes from '@/routes/microwave';
import siteRoutes from '@/routes/site';
import rauRoutes from '@/routes/rau';
import SiteEquipmentList from '@/components/site-equipment/SiteEquipmentList.vue';
import { microwaveRoleLabel } from '@/utils/microwaveRole';
import { hasPermission } from '@/utils/permissions';

defineProps({
    site: { type: Object, required: true },
    microwave: { type: Object, required: true },
});

const canEdit = computed(() => hasPermission('site.edit'));

const display = (value) => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return value;
};
</script>

<template>
    <AppLayout :title="`Microwave ${microwave.identifier || microwave.id}`">
        <div class="p-4 pb-28">
            <div class="mx-auto max-w-3xl space-y-4 p-4">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">Microwave</CardTitle>
                    <CardContent class="grid gap-3 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel>Identifier</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.identifier) }}</p>
                        </div>
                        <div>
                            <InputLabel>Status</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.status_label) }}</p>
                        </div>
                        <div>
                            <InputLabel>Role</InputLabel>
                            <p class="mt-1 text-sm">{{ microwave.role_label || microwaveRoleLabel(microwave.role) }}</p>
                        </div>
                        <div>
                            <InputLabel>Model</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.model) }}</p>
                        </div>
                        <div>
                            <InputLabel>Height</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.height) }}</p>
                        </div>
                        <div>
                            <InputLabel>Azimuth</InputLabel>
                            <p class="mt-1 text-sm">{{ display(microwave.azimuth) }}</p>
                        </div>
                    </CardContent>
                </Card>

                <SiteEquipmentList
                    title="RAUs"
                    :site-id="site.id"
                    layout="identifier"
                    :enable-reorder="false"
                    :data-url="rauRoutes.data.url([site.id, microwave.id])"
                    :new-url="rauRoutes.new.url([site.id, microwave.id])"
                    :view-url="(id) => rauRoutes.view.url([site.id, microwave.id, id])"
                    empty-message="No RAUs on this microwave."
                />
            </div>

            <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="button" variant="success" as-child>
                        <Link :href="microwaveRoutes.edit.url([site.id, microwave.id])">
                            <Pencil class="mr-1" />Edit
                        </Link>
                    </Button>
                    <Button type="button" variant="neutral" as-child>
                        <Link :href="siteRoutes.view.url(site.id)">
                            <SkipBack class="mr-1" />Back to site
                        </Link>
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
