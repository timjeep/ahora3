<script setup>
import { useForm, router } from "@inertiajs/vue3";
import { trans } from 'laravel-vue-i18n';
import { Save, SkipBack } from "lucide-vue-next";
import { computed } from "vue";

import BrandUploads from '@/components/BrandUploads.vue';
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from "@/components/ui/card/Card.vue";
import CardContent from "@/components/ui/card/CardContent.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import SmartSelect from '@/components/ui/select/SmartSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import client from '@/routes/client';
import select from '@/routes/select';

const props = defineProps({
    client: Object,
    timezones: Array,
    units: [Array, Object],
    currencies: Array,
    dateFormats: { type: Object, default: () => ({}) },
    timeFormats: { type: Object, default: () => ({}) },
    logoUrl: { type: String, default: '' },
    iconUrl: { type: String, default: '' },
});

const clientForm = useForm({
    name: props.client?.name ?? "",
    email: props.client?.email ?? "",
    telephone: props.client?.telephone ?? "",
    country_code: props.client?.country_code ?? "CA",
    timezone: "America/Toronto",
    units: props.client?.units ?? "metric",
    date_format: props.client?.date_format ?? "j M Y",
    time_format: props.client?.time_format ?? "H:i",
    currency_id: props.client?.currency_id ?? "",
    background_color: props.client?.background_color ?? "",
    logo: null,
    icon: null,
    remove_logo: false,
    remove_icon: false,
});

const colorPicker = computed(() => (/^#[0-9a-fA-F]{6}$/.test(clientForm.background_color) ? clientForm.background_color : "#112233"));

const submitForm = () => updateClient();
const updateClient = () => clientForm.put(client.update.url(), { forceFormData: true });

const cancelClient = () => {
    router.visit(client.show.url());
};

</script>

<template>
    <AppLayout title="Edit Organization">

        <!-- Add bottom padding so fixed footer doesn't cover content -->
        <div class="p-4 pb-28">
            <form id="clientForm" @submit.prevent="submitForm" enctype="multipart/form-data">
                <div class="mx-auto max-w-7xl p-4 pb-10 columns-[18rem] sm:columns-[20rem] lg:columns-[22rem] xl:columns-[24rem] gap-x-4">
                    <!-- User Information Card -->
                    <Card class="w-full p-4 mb-4 break-inside-avoid">
                        <CardTitle class="text-center">Organization Information</CardTitle>

                        <div class="pt-2 mr-2">
                            <InputLabel for="name">Name</InputLabel>
                            <TextInput id="name" v-model="clientForm.name" type="text" class="mt-1 block w-full" required placeholder="User Name" autocomplete="false" />
                            <InputError class="mt-2" :message="clientForm.errors.name" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="email">Email</InputLabel>
                            <TextInput id="email" v-model="clientForm.email" type="email" class="mt-1 block w-full" placeholder="Email" autocomplete="false" />
                            <InputError class="mt-2" :message="clientForm.errors.email" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="telephone">Telephone</InputLabel>
                            <TextInput id="telephone" v-model="clientForm.telephone" type="text" class="mt-1 block w-full" placeholder="Telephone" autocomplete="false" />
                            <InputError class="mt-2" :message="clientForm.errors.telephone" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="country_code">Country</InputLabel>
                            <SmartSelect id="country_code" v-model="clientForm.country_code" placeholder="Search countries..." dataType="model" :endpoint="select.country.url()" queryParam="search"
                                :minChars="0" :multiple="false" labelIndex="name" valueIndex="code" class="block w-full mt-1" autocomplete="false" />
                            <InputError class="mt-2" :message="clientForm.errors.country_code" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="timezone">Timezone</InputLabel>
                            <SmartSelect id="timezone" v-model="clientForm.timezone" placeholder="Search timezones..." dataType="list" :data="timezones" queryParam="search" :minChars="0"
                                :multiple="false" class="block w-full mt-1" autocomplete="false" />
                            <InputError class="mt-2" :message="clientForm.errors.timezone" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="units">Units</InputLabel>
                            <SelectDropdown id="units" v-model="clientForm.units" dataType="assoc" :data="units" class="mt-1 block w-full" placeholder="Units" />
                            <InputError class="mt-2" :message="clientForm.errors.units" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="date_format">Report date format</InputLabel>
                            <SelectDropdown id="date_format" v-model="clientForm.date_format" dataType="assoc" :data="dateFormats" class="mt-1 block w-full" placeholder="Date format" />
                            <InputError class="mt-2" :message="clientForm.errors.date_format" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="time_format">Report time format</InputLabel>
                            <SelectDropdown id="time_format" v-model="clientForm.time_format" dataType="assoc" :data="timeFormats" class="mt-1 block w-full" placeholder="Time format" />
                            <p class="text-muted-foreground mt-1 text-xs">Used for the generated date time on this client’s reports.</p>
                            <InputError class="mt-2" :message="clientForm.errors.time_format" />
                        </div>

                        <div class="pt-2 mr-2">
                            <InputLabel for="currency_id">Currency</InputLabel>
                            <SelectDropdown id="currency_id" v-model="clientForm.currency_id" class="mt-1 block w-full" :data="currencies" allow-empty empty-label="No currency" />
                            <InputError class="mt-2" :message="clientForm.errors.currency_id" />
                        </div>
                    </Card>
                    <Card class="w-full p-4 mb-4 break-inside-avoid">
                        <CardTitle class="text-center">Branding</CardTitle>
                        <CardContent class="pt-2">
                            <BrandUploads
                                :logo="clientForm.logo"
                                :icon="clientForm.icon"
                                :remove-logo="clientForm.remove_logo"
                                :remove-icon="clientForm.remove_icon"
                                :logo-url="logoUrl"
                                :icon-url="iconUrl"
                                :logo-error="clientForm.errors.logo"
                                :icon-error="clientForm.errors.icon"
                                @update:logo="clientForm.logo = $event"
                                @update:icon="clientForm.icon = $event"
                                @update:remove-logo="clientForm.remove_logo = $event"
                                @update:remove-icon="clientForm.remove_icon = $event"
                            />
                            <div class="pt-4">
                                <InputLabel for="background_color">Color scheme</InputLabel>
                                <div class="mt-1 flex items-center gap-3">
                                    <input id="background_color" :value="colorPicker" type="color" class="border-input h-9 w-14 cursor-pointer rounded-md border bg-transparent p-1" @input="clientForm.background_color = $event.target.value" />
                                    <TextInput v-model="clientForm.background_color" type="text" class="block w-full" placeholder="#112233" />
                                </div>
                                <p class="text-muted-foreground mt-1 text-xs">Saved for later use, such as reports.</p>
                                <InputError class="mt-2" :message="clientForm.errors.background_color" />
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
                        <Button class="mr-2" type="button" variant="neutral" @click="cancelClient()">
                            <SkipBack class="mr-1" />{{ trans('common.cancel') }}
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>