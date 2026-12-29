<script setup>
import { useForm, router, usePage } from "@inertiajs/vue3";
import { Save, Trash2, SkipBack, Navigation } from "lucide-vue-next";
import { computed, onMounted, ref } from "vue";

import DeleteModal from "@/components/DeleteModal.vue";
import GoogleMap from "@/components/GoogleMap.vue";
import InputError from "@/components/InputError.vue";
import Button from "@/components/ui/button/Button.vue";
import Card from "@/components/ui/card/Card.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import TextInput from "@/components/ui/input/Input.vue";
import InputLabel from "@/components/ui/label/Label.vue";
import AppLayout from "@/layouts/AppLayout.vue";
import siteRoutes from "@/routes/site";
import SmartSelect from "@/components/ui/select/SmartSelect.vue";
import CardContent from "@/components/ui/card/CardContent.vue";
import select from "@/routes/select";

const props = defineProps({
    site: { type: Object, default: null },
});

const page = usePage();
const debug = page.props.debug ?? false;

const OWNER_MAIN = 1;
const OWNER_SECONDARY = 2;

function clientsFromSite(site) {
    const clients = site?.clients ?? [];
    const owner = clients.find((client) => Number(client.pivot?.owner) === OWNER_MAIN) ?? null;
    const colocations = clients.filter((client) => Number(client.pivot?.owner) === OWNER_SECONDARY);

    return {
        owner_id: owner?.id ?? null,
        colocate_ids: colocations.map((client) => client.id),
        ownerClient: owner,
        colocateClients: colocations,
    };
}

const siteForm = useForm({
    id: null,
    identifier: "",
    name: "",
    owner_id: null,
    colocate_ids: [],
    description: "",
    latitude: null,
    longitude: null,
    island: "",
    country_code: null,
});

onMounted(() => {
    if (debug) console.log('props: ', props);
    if (!props.site) {
        return;
    }

    const coordinates = props.site.location?.coordinates;
    const { ownerClient, colocateClients } = clientsFromSite(props.site);

    Object.assign(siteForm, {
        id: props.site.id ?? null,
        identifier: props.site.identifier ?? "",
        name: props.site.name ?? "",
        owner_id: ownerClient ?? null,
        colocate_ids: colocateClients,
        description: props.site.description ?? "",
        latitude: props.site.latitude ?? props.site.location?.latitude ?? coordinates?.[1] ?? null,
        longitude: props.site.longitude ?? props.site.location?.longitude ?? coordinates?.[0] ?? null,
        island: props.site.island ?? "",
        country_code: props.site.country_code ?? null,
    });
});

const submitForm = () => {
    if (siteForm.id) {
        siteForm.put(siteRoutes.update.url([props.site.id]));
        return;
    }

    siteForm.post(siteRoutes.create.url());
};

const deleteSite = () => siteForm.delete(siteRoutes.delete.url([props.site.id]));
const cancelSite = () => {
    if (props.site?.id) {
        router.visit(siteRoutes.view.url([props.site.id]));
        return;
    }

    router.visit(siteRoutes.list.url());
};

const showConfirmDelete = ref(false);
const openConfirmDelete = () => {
    showConfirmDelete.value = true;
};
const closeConfirmDelete = () => {
    showConfirmDelete.value = false;
};

const hasCoordinates = computed(() => siteForm.latitude !== null && siteForm.longitude !== null && siteForm.latitude !== "" && siteForm.longitude !== "");

const mapsDirectionsUrl = computed(() => {
    if (!hasCoordinates.value) {
        return null;
    }

    return `https://www.google.com/maps?daddr=${siteForm.latitude},${siteForm.longitude}`;
});

const sitePhoto = computed(() => props.site?.photo_url ?? props.site?.photo ?? props.site?.avatar ?? null);
</script>

<template>
    <AppLayout :title="site?.id ? 'Edit Site' : 'Create Site'">
        <!-- Add bottom padding so fixed footer doesn't cover content -->
        <div class="p-4 pb-28">
            <form id="siteForm" @submit.prevent="submitForm" enctype="multipart/form-data">
                <div class="mx-auto max-w-7xl p-4">
                    <Card class="w-full p-4 mb-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>{{ siteForm.id ? `Edit Site (${siteForm.id})` : "Create Site" }}</CardTitle>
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
                                    <InputLabel for="identifier">ID</InputLabel>
                                    <TextInput id="identifier" v-model="siteForm.identifier" type="text" class="mt-1 block w-full" placeholder="Short ID" />
                                    <InputError class="mt-2" :message="siteForm.errors.identifier" />
                                </div>

                                <div>
                                    <InputLabel for="name">Name</InputLabel>
                                    <TextInput id="name" v-model="siteForm.name" type="text" class="mt-1 block w-full" required placeholder="Site Name" />
                                    <InputError class="mt-2" :message="siteForm.errors.name" />
                                </div>

                                <div v-if="sitePhoto" class="hidden md:flex items-end">
                                    <img :src="sitePhoto" alt="Site photo" class="h-24 w-24 rounded-lg object-cover border" />
                                </div>
                            </div>

                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="owner_id">Client Owner</InputLabel>
                                    <SmartSelect
                                        id="owner_id"
                                        v-model="siteForm.owner_id"
                                        placeholder="Select owner..."
                                        dataType="model"
                                        :endpoint="select.client.url()"
                                        queryParam="search"
                                        :minChars="0"
                                        :multiple="false"
                                        loadsObjects
                                        labelIndex="name"
                                        valueIndex="id"
                                        class="block w-full mt-1"
                                    />
                                    <InputError class="mt-2" :message="siteForm.errors.owner_id" />
                                </div>
                                <div>
                                    <InputLabel for="colocate_ids">Client Colocations</InputLabel>
                                    <SmartSelect
                                        id="colocate_ids"
                                        v-model="siteForm.colocate_ids"
                                        placeholder="Select colocations..."
                                        dataType="model"
                                        :endpoint="select.client.url()"
                                        queryParam="search"
                                        :minChars="0"
                                        :multiple="true"
                                        loadsObjects
                                        labelIndex="name"
                                        valueIndex="id"
                                        class="block w-full mt-1"
                                    />
                                    <InputError class="mt-2" :message="siteForm.errors.colocate_ids" />
                                </div>
                            </div>

                            <div>
                                <InputLabel for="description">Notes</InputLabel>
                                <textarea
                                    id="description"
                                    v-model="siteForm.description"
                                    class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background"
                                    rows="4"
                                    placeholder="Notes"
                                />
                                <InputError class="mt-2" :message="siteForm.errors.description" />
                            </div>

                            <div class="grid gap-4 lg:grid-cols-[20rem_1fr]">
                                <div class="space-y-3">
                                    <div>
                                        <InputLabel for="latitude">Latitude</InputLabel>
                                        <TextInput id="latitude" v-model="siteForm.latitude" type="number" step="any" class="mt-1 block w-full" placeholder="Latitude" />
                                        <InputError class="mt-2" :message="siteForm.errors.latitude" />
                                    </div>

                                    <div>
                                        <InputLabel for="longitude">Longitude</InputLabel>
                                        <TextInput id="longitude" v-model="siteForm.longitude" type="number" step="any" class="mt-1 block w-full" placeholder="Longitude" />
                                        <InputError class="mt-2" :message="siteForm.errors.longitude" />
                                    </div>

                                    <div>
                                        <InputLabel for="island">Island</InputLabel>
                                        <TextInput id="island" v-model="siteForm.island" type="text" class="mt-1 block w-full" placeholder="Island" />
                                        <InputError class="mt-2" :message="siteForm.errors.island" />
                                    </div>

                                    <div>
                                        <InputLabel for="country_code">Country</InputLabel>
                                        <SmartSelect
                                            id="country_code"
                                            v-model="siteForm.country_code"
                                            placeholder="Search countries..."
                                            dataType="model"
                                            :endpoint="select.country.url()"
                                            queryParam="search"
                                            :minChars="0"
                                            :multiple="false"
                                            labelIndex="name"
                                            valueIndex="code"
                                            class="block w-full mt-1"
                                        />
                                        <InputError class="mt-2" :message="siteForm.errors.country_code" />
                                    </div>
                                </div>

                                <div class="overflow-hidden rounded-lg border bg-muted/20 min-h-[260px]">
                                    <GoogleMap
                                        v-if="hasCoordinates"
                                        :latitude="siteForm.latitude"
                                        :longitude="siteForm.longitude"
                                    />
                                    <div v-else class="flex h-full min-h-[260px] items-center justify-center text-sm text-muted-foreground">
                                        Enter latitude and longitude to preview map
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div class="fixed bottom-0 right-0 left-0 md:left-[var(--sidebar-width)] z-50 bg-white/30 dark:bg-gray-900/30 backdrop-blur">
                    <div class="py-3 flex justify-center">
                        <Button class="mr-2" type="button" variant="success" @click="submitForm">
                            <Save class="mr-1" />
                            <span v-if="siteForm.id">Update</span>
                            <span v-else>Create</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="cancelSite()">
                            <SkipBack class="mr-1" />{{ siteForm.id ? 'Cancel' : 'Back' }}
                        </Button>
                        <Button v-if="siteForm.id && site && !site.deleted_at" type="button" variant="destructive" @click="openConfirmDelete">
                            <Trash2 class="mr-1" />Delete
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
    <DeleteModal :show="showConfirmDelete" item_type="site" :item_id="site?.id" :name="site?.name" @delete="deleteSite" @close="closeConfirmDelete" />
</template>