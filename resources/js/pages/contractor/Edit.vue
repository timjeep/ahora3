<script setup>
import { useForm, usePage, router, Head } from "@inertiajs/vue3";
import { trans } from 'laravel-vue-i18n';
import { Save, SkipBack } from "lucide-vue-next";
import { onMounted, ref, computed } from "vue";

import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from "@/components/ui/card/Card.vue";
import CardContent from "@/components/ui/card/CardContent.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import SelectHorizontal from '@/components/ui/select/SelectHorizontal.vue';
import SmartSelect from '@/components/ui/select/SmartSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import contractor from '@/routes/contractor';
import select from '@/routes/select';

const props = defineProps({
    contractor: Object,
    timezones: Array,
    units: [Array, Object],
    currencies: Array,
    visibilityOptions: [Array, Object],
    discoverableOptions: [Array, Object],
});

const contractorForm = useForm({
    id: null,
    name: "",
    contact_name: "",
    contact_email: "",
    contact_phone: "",
    country_code: "CA",
    timezone: "America/Toronto",
    units: "metric",
    currency: props.currencies?.[0] ?? null,
    discoverable: "name",
    visibility: ["name"],
});

onMounted(() => {
    if (props.contractor) {
        Object.assign(contractorForm, props.contractor);
    }
});

const submitForm = () => updateContractor();
const updateContractor = () => contractorForm.put(contractor.update.url());

const cancelContractor = () => {
    router.visit(contractor.dashboard.url());
};

</script>

<template>
    <AppLayout title="Edit Organization">

        <!-- Add bottom padding so fixed footer doesn't cover content -->
        <div class="p-4 pb-28">
            <form id="contractorForm" @submit.prevent="submitForm" enctype="multipart/form-data">
                <div class="mx-auto max-w-7xl p-4 pb-10 columns-[18rem] sm:columns-[20rem] lg:columns-[22rem] xl:columns-[24rem] gap-x-4">
                    <!-- User Information Card -->
                    <Card class="w-full p-4 mb-4 break-inside-avoid">
                        <CardTitle class="text-center">Organization Information</CardTitle>

                        <div class="pt-2 mr-2">
                            <InputLabel for="name">Name</InputLabel>
                            <TextInput id="name" v-model="contractorForm.name" type="text" class="mt-1 block w-full" required placeholder="User Name" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.name" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="contact_name">Contact Name</InputLabel>
                            <TextInput id="contact_name" v-model="contractorForm.contact_name" type="text" class="mt-1 block w-full" required placeholder="Contact Name" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.contact_name" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="contact_email">Contact Email</InputLabel>
                            <TextInput id="contact_email" v-model="contractorForm.contact_email" type="email" class="mt-1 block w-full" required placeholder="Contact Email" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.contact_email" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="contact_phone">Contact Phone</InputLabel>
                            <TextInput id="contact_phone" v-model="contractorForm.contact_phone" type="text" class="mt-1 block w-full" required placeholder="Contact Phone" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.contact_phone" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="country_code">Country</InputLabel>
                            <SmartSelect id="country_code" v-model="contractorForm.country_code" placeholder="Search countries..." dataType="model" :endpoint="select.country.url()" queryParam="search"
                                :minChars="0" :multiple="false" labelIndex="name" valueIndex="code" class="block w-full mt-1" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.country_code" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="timezone">Timezone</InputLabel>
                            <SmartSelect id="timezone" v-model="contractorForm.timezone" placeholder="Search timezones..." dataType="list" :data="timezones" queryParam="search" :minChars="0"
                                :multiple="false" class="block w-full mt-1" autocomplete="false" />
                            <InputError class="mt-2" :message="contractorForm.errors.timezone" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="units">Units</InputLabel>
                            <SelectDropdown id="units" v-model="contractorForm.units" dataType="assoc" :data="units" class="mt-1 block w-full" placeholder="Units" />
                            <InputError class="mt-2" :message="contractorForm.errors.units" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="currency">Currency</InputLabel>
                            <SelectDropdown id="currency" v-model="contractorForm.currency" dataType="list" :data="currencies" class="mt-1 block w-full" placeholder="Currency" />
                            <InputError class="mt-2" :message="contractorForm.errors.currency" />
                        </div>
                    </Card>
                    <Card class="w-full p-4 mb-4 break-inside-avoid">
                        <CardTitle class="text-center">Connection Settings</CardTitle>
                        <CardContent class="pt-2">
                            <div class="pt-2">
                                <InputLabel for="discoverable">Discoverable</InputLabel>
                                <SelectHorizontal id="discoverable" v-model="contractorForm.discoverable" :options="discoverableOptions" class="mt-1 block w-full" placeholder="Discoverable" />
                                <InputError class="mt-2" :message="contractorForm.errors.discoverable" />
                            </div>
                            <div v-if="contractorForm.discoverable !== 'none'" class="pt-2">
                                <InputLabel for="visibility">Allow others to search for you by:</InputLabel>
                                <SelectHorizontal id="visibility" v-model="contractorForm.visibility" :options="visibilityOptions" class="mt-1 block w-full" :multiple="true"/>
                                <InputError class="mt-2" :message="contractorForm.errors.visibility" />
                            </div>
                        </CardContent>
                    </Card>
                </div>
                <div class="fixed bottom-0 right-0 left-0 md:left-[var(--sidebar-width)] z-50 bg-white/30 dark:bg-gray-900/30 backdrop-blur">
                    <div class="py-3 flex justify-center">
                        <Button class="mr-2" type="button" variant="success" @click="submitForm">
                            <Save class="mr-1" />
                            <span>{{ trans('common.update') }}</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="cancelContractor()">
                            <SkipBack class="mr-1" />{{ trans('common.cancel') }}
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>