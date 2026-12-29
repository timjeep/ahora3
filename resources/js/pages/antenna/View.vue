<script setup>
import { Link, router } from '@inertiajs/vue3';
import { Pencil, SkipBack } from 'lucide-vue-next';
import { computed } from 'vue';

import Button from '@/components/ui/button/Button.vue';
import Card from '@/components/ui/card/Card.vue';
import CardContent from '@/components/ui/card/CardContent.vue';
import CardTitle from '@/components/ui/card/CardTitle.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SiteEquipmentList from '@/components/site-equipment/SiteEquipmentList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import antennaRoutes from '@/routes/antenna';
import siteRoutes from '@/routes/site';
import { hasPermission } from '@/utils/permissions';

const props = defineProps({
    site: { type: Object, required: true },
    antenna: { type: Object, required: true },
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
    <AppLayout :title="`Antenna ${antenna.identifier || antenna.id}`">
        <div class="p-4 pb-28">
            <div class="mx-auto max-w-5xl space-y-4 p-4">
                <Card class="w-full p-4">
                    <CardTitle class="mb-4">Antenna</CardTitle>
                    <CardContent class="grid gap-3 p-0 sm:grid-cols-2">
                        <div>
                            <InputLabel>Identifier</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.identifier) }}</p>
                        </div>
                        <div>
                            <InputLabel>Status</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.status_label) }}</p>
                        </div>
                        <div>
                            <InputLabel>Sector</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.sector) }}</p>
                        </div>
                        <div>
                            <InputLabel>Height</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.height) }}</p>
                        </div>
                        <div>
                            <InputLabel>Azimuth</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.azimuth) }}</p>
                        </div>
                        <div>
                            <InputLabel>MDT</InputLabel>
                            <p class="mt-1 text-sm">{{ display(antenna.mdt) }}</p>
                        </div>
                    </CardContent>
                </Card>

                <SiteEquipmentList
                    title="Ports"
                    :site-id="site.id"
                    layout="band"
                    show-edt
                    :enable-reorder="false"
                    :data-url="`/site/${site.id}/antenna/${antenna.id}/port/data`"
                    :new-url="`/site/${site.id}/antenna/${antenna.id}/port/new`"
                    :view-url="(id) => `/site/${site.id}/antenna/${antenna.id}/port/${id}`"
                    empty-message="No ports on this antenna."
                />

                <SiteEquipmentList
                    title="Radios"
                    :site-id="site.id"
                    layout="band"
                    :enable-reorder="false"
                    sort-by="technology"
                    :data-url="`/site/${site.id}/antenna/${antenna.id}/radio/data`"
                    :new-url="`/site/${site.id}/antenna/${antenna.id}/radio/new`"
                    :view-url="(id) => `/site/${site.id}/antenna/${antenna.id}/radio/${id}`"
                    empty-message="No radios on this antenna."
                />
            </div>

            <div class="fixed bottom-0 right-0 left-0 z-50 bg-white/30 backdrop-blur md:left-[var(--sidebar-width)] dark:bg-gray-900/30">
                <div class="flex justify-center py-3">
                    <Button v-if="canEdit" class="mr-2" type="button" variant="success" as-child>
                        <Link :href="antennaRoutes.edit.url([site.id, antenna.id])">
                            <Pencil class="mr-1" />Edit
                        </Link>
                    </Button>
                    <Button type="button" variant="neutral" as-child>
                        <Link :href="siteRoutes.view.url(site.id)">
                            <SkipBack class="mr-1" />Back
                        </Link>
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
