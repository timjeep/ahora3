<script setup>
import { router } from "@inertiajs/vue3";
import { Pencil, SkipBack, Navigation } from "lucide-vue-next";
import { computed } from "vue";

import GoogleMap from "@/components/GoogleMap.vue";
import SiteEquipmentList from "@/components/site-equipment/SiteEquipmentList.vue";
import Button from "@/components/ui/button/Button.vue";
import Card from "@/components/ui/card/Card.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import InputLabel from "@/components/ui/label/Label.vue";
import AppLayout from "@/layouts/AppLayout.vue";
import siteRoutes from "@/routes/site";
import antennaRoutes from "@/routes/antenna";
import microwaveRoutes from "@/routes/microwave";
import fwaRoutes from "@/routes/fwa";
import CardContent from "@/components/ui/card/CardContent.vue";
import { MICROWAVE_STATUS_OPTIONS } from "@/utils/equipmentStatus";
import { hasPermission } from "@/utils/permissions";

const props = defineProps({
    site: { type: Object, required: true },
});

const OWNER_MAIN = 1;
const OWNER_SECONDARY = 2;

function clientsFromSite(site) {
    const clients = site?.clients ?? [];
    const owner = clients.find((client) => Number(client.pivot?.owner) === OWNER_MAIN) ?? null;
    const colocations = clients.filter((client) => Number(client.pivot?.owner) === OWNER_SECONDARY);

    return { owner, colocations };
}

const { owner, colocations } = clientsFromSite(props.site);

const coordinates = props.site.location?.coordinates ?? null;

const latitude = props.site.latitude ?? props.site.location?.latitude ?? coordinates?.[1] ?? null;
const longitude = props.site.longitude ?? props.site.location?.longitude ?? coordinates?.[0] ?? null;

const hasCoordinates = computed(
    () => latitude !== null && longitude !== null && latitude !== "" && longitude !== "",
);

const mapsDirectionsUrl = computed(() => {
    if (!hasCoordinates.value) {
        return null;
    }

    return `https://www.google.com/maps?daddr=${latitude},${longitude}`;
});

const sitePhoto = computed(() => props.site?.photo_url ?? props.site?.photo ?? props.site?.avatar ?? null);

const countryLabel = computed(() => props.site.country?.name ?? props.site.country_code ?? "—");

const colocationLabel = computed(() => {
    if (!colocations.length) {
        return "—";
    }

    return colocations.map((client) => client.name).join(", ");
});

const display = (value) => {
    if (value === null || value === undefined || value === "") {
        return "—";
    }

    return value;
};

const canEdit = computed(() => hasPermission("site.edit"));

const goToList = () => router.visit(siteRoutes.list.url());

const goToEdit = () => router.visit(siteRoutes.edit.url([props.site.id]));
</script>

<template>
    <AppLayout :title="`Site ${site.identifier}`">
        <div class="p-4 pb-28">
            <div class="mx-auto max-w-7xl p-4">
                <Card class="w-full p-4 mb-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <CardTitle>Site {{ site.identifier }}</CardTitle>
                        <div class="flex items-center gap-2">
                            <Button
                                v-if="mapsDirectionsUrl"
                                type="button"
                                variant="outline"
                                as-child
                            >
                                <a :href="mapsDirectionsUrl" target="_blank" rel="noopener noreferrer">
                                    <Navigation class="mr-1 h-4 w-4" />Directions
                                </a>
                            </Button>
                        </div>
                    </div>

                    <CardContent class="space-y-4 p-0">
                        <div class="grid gap-3 md:grid-cols-[12rem_1fr_auto]">
                            <div>
                                <InputLabel>ID</InputLabel>
                                <p class="mt-1 text-sm">{{ display(site.identifier) }}</p>
                            </div>

                            <div>
                                <InputLabel>Name</InputLabel>
                                <p class="mt-1 text-sm">{{ display(site.name) }}</p>
                            </div>

                            <div v-if="sitePhoto" class="hidden md:flex items-end">
                                <img :src="sitePhoto" alt="Site photo" class="h-24 w-24 rounded-lg object-cover border" />
                            </div>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <div>
                                <InputLabel>Client Owner</InputLabel>
                                <p class="mt-1 text-sm">{{ display(owner?.name) }}</p>
                            </div>
                            <div>
                                <InputLabel>Client Colocations</InputLabel>
                                <p class="mt-1 text-sm">{{ colocationLabel }}</p>
                            </div>
                        </div>

                        <div v-if="site.description">
                            <InputLabel>Notes</InputLabel>
                            <p class="mt-1 whitespace-pre-wrap text-sm">{{ site.description }}</p>
                        </div>

                        <div class="grid gap-4 lg:grid-cols-[20rem_1fr]">
                            <div class="space-y-3">
                                <div>
                                    <InputLabel>Latitude</InputLabel>
                                    <p class="mt-1 text-sm">{{ display(latitude) }}</p>
                                </div>

                                <div>
                                    <InputLabel>Longitude</InputLabel>
                                    <p class="mt-1 text-sm">{{ display(longitude) }}</p>
                                </div>

                                <div>
                                    <InputLabel>Island</InputLabel>
                                    <p class="mt-1 text-sm">{{ display(site.island) }}</p>
                                </div>

                                <div>
                                    <InputLabel>Country</InputLabel>
                                    <p class="mt-1 text-sm">{{ countryLabel }}</p>
                                </div>
                            </div>

                            <div class="overflow-hidden rounded-lg border bg-muted/20 min-h-[260px]">
                                <GoogleMap
                                    v-if="hasCoordinates"
                                    :latitude="latitude"
                                    :longitude="longitude"
                                />
                                <div
                                    v-else
                                    class="flex h-full min-h-[260px] items-center justify-center text-sm text-muted-foreground"
                                >
                                    No location set
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div class="mt-4 space-y-4">
                    <SiteEquipmentList
                        title="Antennas"
                        :site-id="site.id"
                        :data-url="antennaRoutes.data.url(site.id)"
                        :new-url="antennaRoutes.new.url(site.id)"
                        :view-url="(id) => antennaRoutes.view.url([site.id, id])"
                        :reorder-url="(id) => antennaRoutes.reorder.url([site.id, id])"
                        order-key="antenna_order"
                    />
                    <SiteEquipmentList
                        title="Microwaves"
                        :site-id="site.id"
                        :data-url="microwaveRoutes.data.url(site.id)"
                        :new-url="microwaveRoutes.new.url(site.id)"
                        :view-url="(id) => microwaveRoutes.view.url([site.id, id])"
                        :reorder-url="(id) => microwaveRoutes.reorder.url([site.id, id])"
                        order-key="microwave_order"
                        show-model-instead-of-sector
                        show-microwave-role
                        :status-options="MICROWAVE_STATUS_OPTIONS"
                    />
                    <SiteEquipmentList
                        title="FWA"
                        :site-id="site.id"
                        :data-url="fwaRoutes.data.url(site.id)"
                        :new-url="fwaRoutes.new.url(site.id)"
                        :view-url="(id) => fwaRoutes.view.url([site.id, id])"
                        :reorder-url="(id) => fwaRoutes.reorder.url([site.id, id])"
                        order-key="fwa_order"
                    />
                </div>
            </div>

            <div class="fixed bottom-0 right-0 left-0 md:left-[var(--sidebar-width)] z-50 bg-white/30 dark:bg-gray-900/30 backdrop-blur">
                <div class="py-3 flex justify-center">
                    <Button v-if="canEdit" class="mr-2" type="button" variant="success" @click="goToEdit">
                        <Pencil class="mr-1" />Edit
                    </Button>
                    <Button type="button" variant="neutral" @click="goToList">
                        <SkipBack class="mr-1" />Cancel
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
