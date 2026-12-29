<script setup>
import { useForm, router } from "@inertiajs/vue3";
import { Save, Trash2, SkipBack } from "lucide-vue-next";
import { ref } from "vue";

import DeleteModal from "@/components/DeleteModal.vue";
import InputError from "@/components/InputError.vue";
import Button from "@/components/ui/button/Button.vue";
import Card from "@/components/ui/card/Card.vue";
import CardContent from "@/components/ui/card/CardContent.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import TextInput from "@/components/ui/input/Input.vue";
import InputLabel from "@/components/ui/label/Label.vue";
import SelectDropdown from "@/components/ui/select/SelectDropdown.vue";
import SmartSelect from "@/components/ui/select/SmartSelect.vue";
import AppLayout from "@/layouts/AppLayout.vue";
import select from "@/routes/select";

const props = defineProps({
    client: { type: Object, default: null },
    siteCount: { type: Number, default: 0 },
    units: { type: Object, default: () => ({}) },
    formats: { type: Array, default: () => [] },
    dateFormats: { type: Object, default: () => ({}) },
    timeFormats: { type: Object, default: () => ({}) },
    canEdit: { type: Boolean, default: true },
});

const clientForm = useForm({
    name: props.client?.name ?? "",
    long_name: props.client?.long_name ?? "",
    email: props.client?.email ?? "",
    telephone: props.client?.telephone ?? "",
    country_code: props.client?.country_code ?? null,
    units: props.client?.units ?? "metric",
    date_format: props.client?.date_format ?? "j M Y",
    time_format: props.client?.time_format ?? "H:i",
    report_format_id: props.client?.report_format_id ?? "",
});

const assignForm = useForm({
    site_id: "",
    owner: "1",
});

const submitForm = () => {
    if (props.client?.id) {
        clientForm.put(`/contractor/client/${props.client.id}`);
        return;
    }

    clientForm.post("/contractor/client");
};

const deleteClient = () => clientForm.delete(`/contractor/client/${props.client.id}`);
const cancelClient = () => router.visit("/contractor/clients");

const showConfirmDelete = ref(false);

function assignSite() {
    assignForm.post(`/contractor/client/${props.client.id}/site`);
}
</script>

<template>
    <AppLayout :title="client?.id ? 'Edit Client' : 'Create Client'">
        <div class="p-4 pb-28">
            <form id="clientForm" @submit.prevent="submitForm">
                <div class="mx-auto max-w-7xl p-4">
                    <Card class="w-full p-4 mb-4">
                        <CardTitle>{{ client?.id ? `Edit Client (${client.name})` : "Create Client" }}</CardTitle>
                        <CardContent class="space-y-4 p-0 pt-4">
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="name">Name</InputLabel>
                                    <TextInput id="name" v-model="clientForm.name" type="text" class="mt-1 block w-full" required placeholder="Client name" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.name" />
                                </div>
                                <div>
                                    <InputLabel for="long_name">Long name</InputLabel>
                                    <TextInput id="long_name" v-model="clientForm.long_name" type="text" class="mt-1 block w-full" placeholder="Long name" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.long_name" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="email">Email</InputLabel>
                                    <TextInput id="email" v-model="clientForm.email" type="email" class="mt-1 block w-full" placeholder="Email" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.email" />
                                </div>
                                <div>
                                    <InputLabel for="telephone">Telephone</InputLabel>
                                    <TextInput id="telephone" v-model="clientForm.telephone" type="text" class="mt-1 block w-full" placeholder="Telephone" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.telephone" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="country_code">Country</InputLabel>
                                    <SmartSelect
                                        id="country_code"
                                        v-model="clientForm.country_code"
                                        placeholder="Search countries..."
                                        dataType="model"
                                        :endpoint="select.country.url()"
                                        queryParam="search"
                                        :minChars="0"
                                        :multiple="false"
                                        labelIndex="name"
                                        valueIndex="code"
                                        class="block w-full mt-1"
                                        :disabled="!canEdit"
                                    />
                                    <InputError class="mt-2" :message="clientForm.errors.country_code" />
                                </div>
                                <div>
                                    <InputLabel for="units">Units</InputLabel>
                                    <SelectDropdown id="units" v-model="clientForm.units" dataType="assoc" :data="units" class="mt-1 block w-full" placeholder="Units" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.units" />
                                </div>
                            </div>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <InputLabel for="date_format">Report date format</InputLabel>
                                    <SelectDropdown id="date_format" v-model="clientForm.date_format" dataType="assoc" :data="dateFormats" class="mt-1 block w-full" placeholder="Date format" :disabled="!canEdit" />
                                    <InputError class="mt-2" :message="clientForm.errors.date_format" />
                                </div>
                                <div>
                                    <InputLabel for="time_format">Report time format</InputLabel>
                                    <SelectDropdown id="time_format" v-model="clientForm.time_format" dataType="assoc" :data="timeFormats" class="mt-1 block w-full" placeholder="Time format" :disabled="!canEdit" />
                                    <p class="text-muted-foreground mt-1 text-xs">Used for the generated date time on this client’s reports.</p>
                                    <InputError class="mt-2" :message="clientForm.errors.time_format" />
                                </div>
                            </div>
                            <div>
                                <InputLabel for="report_format_id">Preferred report format</InputLabel>
                                <select id="report_format_id" v-model="clientForm.report_format_id" class="border-input bg-background mt-1 block w-full rounded-md border px-3 py-2 text-sm" :disabled="!canEdit">
                                    <option value="">No preferred format</option>
                                    <option v-for="format in formats" :key="format.id" :value="format.id">{{ format.name }}</option>
                                </select>
                                <InputError class="mt-2" :message="clientForm.errors.report_format_id" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="client?.id" class="w-full p-4 mb-4">
                        <CardTitle>Sites</CardTitle>
                        <CardContent class="space-y-4 p-0 pt-4">
                            <p class="text-sm">{{ siteCount }} assigned.</p>

                            <form v-if="canEdit" class="grid gap-3 md:grid-cols-[1fr_12rem_auto] md:items-end" @submit.prevent="assignSite">
                                <div>
                                    <InputLabel for="site_id">Assign to site</InputLabel>
                                    <SmartSelect
                                        id="site_id"
                                        v-model="assignForm.site_id"
                                        placeholder="Search sites..."
                                        dataType="model"
                                        endpoint="/contractor/client/sites"
                                        queryParam="search"
                                        :minChars="0"
                                        :multiple="false"
                                        labelIndex="name"
                                        valueIndex="id"
                                        class="mt-1 block w-full"
                                    />
                                    <InputError class="mt-2" :message="assignForm.errors.site_id" />
                                </div>
                                <div>
                                    <InputLabel for="owner">Role on site</InputLabel>
                                    <SelectDropdown
                                        id="owner"
                                        v-model="assignForm.owner"
                                        :data="[{ id: '1', name: 'Owner' }, { id: '2', name: 'Colocate' }]"
                                        dataType="object"
                                        keyIndex="id"
                                        valueIndex="id"
                                        labelIndex="name"
                                        class="mt-1 block w-full"
                                    />
                                </div>
                                <Button type="submit" variant="outline" :disabled="assignForm.processing">Assign</Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>

                <div class="fixed bottom-0 right-0 left-0 md:left-[var(--sidebar-width)] z-50 bg-white/30 dark:bg-gray-900/30 backdrop-blur">
                    <div class="py-3 flex justify-center">
                        <Button v-if="canEdit" class="mr-2" type="button" variant="success" @click="submitForm">
                            <Save class="mr-1" />
                            <span v-if="client?.id">Update</span>
                            <span v-else>Create</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="cancelClient()">
                            <SkipBack class="mr-1" />{{ client?.id ? 'Cancel' : 'Back' }}
                        </Button>
                        <Button v-if="canEdit && client?.id" type="button" variant="destructive" @click="showConfirmDelete = true">
                            <Trash2 class="mr-1" />Remove
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
    <DeleteModal :show="showConfirmDelete" item_type="client" :item_id="client?.id" :name="client?.name" @delete="deleteClient" @close="showConfirmDelete = false" />
</template>
