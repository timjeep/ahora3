<script setup>
import { useForm, usePage, router, Head } from "@inertiajs/vue3";
import { Save, Trash2, SkipBack, Plus, X, Mail, CheckCircle2, XCircle, ShieldUser, ShieldOff, ArchiveRestore } from "lucide-vue-next";
import { onMounted, ref, computed } from "vue";

import DeleteModal from "@/components/DeleteModal.vue";
import InputError from '@/components/InputError.vue';
import Button from '@/components/ui/button/Button.vue';
import Card from "@/components/ui/card/Card.vue";
import CardTitle from "@/components/ui/card/CardTitle.vue";
import Toggle from '@/components/ui/checkbox/Toggle.vue';
import TextInput from '@/components/ui/input/Input.vue';
import InputLabel from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import adminUser from '@/routes/admin/user';
import SelectDropdown from '@/components/ui/select/SelectDropdown.vue';
import SmartSelect from '@/components/ui/select/SmartSelect.vue';
import CardContent from "@/components/ui/card/CardContent.vue";
import select from '@/routes/select';
import adminSelect from '@/routes/admin/select';

const props = defineProps({
    user: Object,
    provider_logins: Object,
    roles: [Array, Object],
    contractorQualifications: { type: Object, default: () => ({}) },
    timezones: Array,
    units: [Array, Object],
    has_mfa: { type: Boolean, default: false },
});

onMounted(() => {
    console.log('props: ', props);
});

const availableClientRoles = computed(() => {
    return props.allClients.find(c => c.id === newClient.value.client_id)?.availableRoles || [];
});

const availableContractorRoles = computed(() => {
    return props.allContractors.find(c => c.id === newContractor.value.contractor_id)?.availableRoles || [];
});

const availableContractorQualifications = computed(() => props.contractorQualifications ?? {});

const hasContractorQualificationOptions = computed(() => Object.keys(availableContractorQualifications.value).length > 0);


const userForm = useForm({
    id: null,
    username: null,
    name: "",
    email: null,
    password: "",
    country_code: null,
    timezone: null,
    units: null,
    role: null,
    password_confirmation: "",
    disabled: false,
});

const newClient = ref({
    client_id: '',
    role: null
});
const addClientError = ref(null);

const newContractor = ref({
    contractor_id: '',
    role: null,
    qualification: null,
});
const addContractorError = ref(null);

onMounted(() => {
    //    console.log('props.user: ',props?.user);
    console.log('props: ', props);
    if (props.user) {
        Object.assign(userForm, {
            id: props.user.id,
            username: props.user.username,
            name: props.user.name,
            email: props.user.email,
            country_code: props.user.country_code,
            timezone: props.user.timezone,
            units: props.user.units,
            disabled: props.user.disabled_at ? true : false,
        });
    }
    console.log('userForm: ', userForm);
});

const submitForm = () => (userForm.id ? updateUser() : addUser());
const updateUser = () => userForm.put(adminUser.update.url([props.user.id]));
const addUser = () => userForm.post(adminUser.create.url());
const deleteUser = () => userForm.delete(adminUser.delete.url([props.user.id]));
const cancelUser = () => {
    router.visit(adminUser.list.url());
};

const getContractorQualificationLabel = (contractorAssociation) => {
    const q = contractorAssociation?.qualification;
    if (!q) {
        return null;
    }
    const label = props.contractorQualifications?.[q];

    return label || q;
};

const showConfirmDelete = ref(false);
function openConfirmDelete() {
    showConfirmDelete.value = true;
}
function closeConfirmDelete() {
    showConfirmDelete.value = false;
}

// Send reset password email
const sendingResetEmail = ref(false);
const sendResetPasswordEmail = () => {
    if (!props.user?.id) return;

    sendingResetEmail.value = true;
    router.post(adminUser.send - reset - password.url([props.user.id]), {}, {
        onSuccess: () => {
            sendingResetEmail.value = false;
        },
        onError: () => {
            sendingResetEmail.value = false;
        }
    });
};
</script>

<template>
    <AppLayout :title="user?.id ? 'Edit User' : 'New User'">
        <!-- Add bottom padding so fixed footer doesn't cover content -->
        <div class="p-4 pb-28">
            <form id="userForm" @submit.prevent="submitForm" enctype="multipart/form-data">
                <div class="mx-auto max-w-7xl p-4 columns-[18rem] sm:columns-[20rem] lg:columns-[22rem] xl:columns-[24rem] gap-x-4">
                    <!-- User Information Card -->
                    <Card class="w-full mb-4 break-inside-avoid">
                        <CardTitle class="text-center my-2">User Information</CardTitle>
                        <CardContent>
                            <div class="pt-2 mr-2">
                                <InputLabel for="name">Name</InputLabel>
                                <TextInput id="name" v-model="userForm.name" type="text" class="mt-1 block w-full" required placeholder="User Name" autocomplete="false" />
                                <InputError class="mt-2" :message="userForm.errors.name" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="email">Email</InputLabel>
                                <TextInput id="email" v-model="userForm.email" type="email" class="mt-1 block w-full" required placeholder="Email" autocomplete="false" />
                                <InputError class="mt-2" :message="userForm.errors.email" />
                            </div>

                            <div v-if="!userForm.id" class="pt-2 mr-2">
                                <InputLabel for="password">Password</InputLabel>
                                <TextInput id="password" v-model="userForm.password" type="password" class="mt-1 block w-full" :required="!userForm.id" placeholder="Password"
                                    autocomplete="new-password" />
                                <InputError class="mt-2" :message="userForm.errors.password" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="country_code">Country</InputLabel>
                                <SmartSelect id="country_code" v-model="userForm.country_code" placeholder="Search countries..." dataType="model" :endpoint="select.country.url()" queryParam="search"
                                    :minChars="0" :multiple="false" labelIndex="name" valueIndex="code" class="block w-full mt-1" autocomplete="false" />
                                <InputError class="mt-2" :message="userForm.errors.country_code" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="timezone">Timezone</InputLabel>
                                <SmartSelect id="timezone" v-model="userForm.timezone" placeholder="Search timezones..." dataType="list" :data="timezones" queryParam="search" :minChars="0"
                                    :multiple="false" class="block w-full mt-1" autocomplete="false" />
                                <InputError class="mt-2" :message="userForm.errors.timezone" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="units">Units</InputLabel>
                                <SelectDropdown id="units" v-model="userForm.units" dataType="assoc" :data="units" class="mt-1 block w-full" placeholder="Units" />
                                <InputError class="mt-2" :message="userForm.errors.units" />
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="userForm.id" class="w-full mb-4 break-inside-avoid">
                        <CardTitle class="text-center py-2">Other Information</CardTitle>
                        <CardContent>
                            <div class="space-y-2 pt-2">
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Last Login</div>
                                    <div class="text-base text-gray-900 dark:text-gray-100">{{ props.user?.lastlogin_at ? new Date(props.user.lastlogin_at).toLocaleString() : 'Never' }}</div>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Email Verified At</div>
                                    <div class="text-base text-gray-900 dark:text-gray-100">{{ props.user?.email_verified_at ? new Date(props.user.email_verified_at).toLocaleString() : 'Never' }}
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Disabled At</div>
                                    <div class="text-base text-gray-900 dark:text-gray-100">{{ props.user?.disabled_at ? new Date(props.user.disabled_at).toLocaleString() : 'Never' }}</div>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Created At</div>
                                    <div class="text-base text-gray-900 dark:text-gray-100">{{ props.user?.created_at ? new Date(props.user.created_at).toLocaleString() : 'Never' }}</div>
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Updated At</div>
                                    <div class="text-base text-gray-900 dark:text-gray-100">{{ props.user?.updated_at ? new Date(props.user.updated_at).toLocaleString() : 'Never' }}</div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="userForm.id" class="w-full mb-4 break-inside-avoid">
                        <CardTitle class="text-center my-2">Security</CardTitle>
                        <CardContent>
                            <div class="pt-2 mr-2">
                                <InputLabel for="disabled" class="flex items-center">
                                    <Toggle id="disabled" v-model="userForm.disabled" class="mr-1" autocomplete="false" />
                                    <span>Disabled</span>
                                </InputLabel>
                                <InputError class="mt-2" :message="userForm.errors.disabled" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="role_id">Role</InputLabel>
                                <SelectDropdown id="role_id" v-model="userForm.role_id" dataType="assoc" :data="roles" allowEmpty emptyLabel="No role" class="mt-1 block w-full" />
                                <InputError class="mt-2" :message="userForm.errors.role_id" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="password">Password</InputLabel>
                                <TextInput id="password" v-model="userForm.password" type="password" class="mt-1 block w-full" placeholder="Password" autocomplete="new-password" />
                                <InputError class="mt-2" :message="userForm.errors.password" />
                            </div>

                            <div class="pt-2 mr-2">
                                <InputLabel for="password_confirmation">Password Confirmation</InputLabel>
                                <TextInput id="password_confirmation" v-model="userForm.password_confirmation" type="password" class="mt-1 block w-full" placeholder="Password Confirmation"
                                    autocomplete="new-password" />
                                <InputError class="mt-2" :message="userForm.errors.password_confirmation" />
                            </div>

                            <div v-if="user?.id" class="pt-4 mr-2">
                                <Button type="button" variant="outline" class="w-full" @click="sendResetPasswordEmail" :disabled="sendingResetEmail">
                                    <Mail class="mr-2 h-4 w-4" />
                                    {{ sendingResetEmail ? 'Sending...' : 'Send Reset Password Email' }}
                                </Button>
                            </div>

                            <div class="flex flex-wrap gap-4 pt-4 mr-2">
                                <div v-for="(connected, provider) in provider_logins" :key="provider" class="relative flex flex-col items-center gap-1" :class="{ 'opacity-30': !connected }"
                                    :title="connected ? (`${provider} connected` + (provider === 'email' ? (props.has_mfa ? ' (MFA)' : ' No MFA') : '')) : `${provider} not connected`">
                                    <img :src="`/social/social-${provider}.png`" :alt="provider" class="w-12 h-12 rounded-md transition-opacity bg-gray-500" />
                                    <CheckCircle2 v-if="connected" class="absolute -top-1 -right-1 w-5 h-5 text-green-500 bg-white dark:bg-gray-800 rounded-full" />
                                    <XCircle v-else class="absolute -top-1 -right-1 w-5 h-5 text-red-500 bg-white dark:bg-gray-800 rounded-full" />
                                    <template v-if="provider === 'email'">
                                        <ShieldUser v-if="props.has_mfa" class="absolute -top-1 -left-1 w-5 h-5 text-green-500 bg-white dark:bg-gray-800 rounded-full" />
                                        <ShieldOff v-else class="absolute -top-1 -left-1 w-5 h-5 text-red-500 bg-white dark:bg-gray-800 rounded-full" />
                                    </template>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                </div>

                <div class="fixed bottom-0 right-0 left-0 md:left-[var(--sidebar-width)] z-50 bg-white/30 dark:bg-gray-900/30 backdrop-blur">
                    <div class="py-3 flex justify-center">
                        <Button class="mr-2" type="submit" variant="success">
                            <Save class="mr-1" />
                            <span v-if="userForm.id">Update</span>
                            <span v-else>Create</span>
                        </Button>
                        <Button class="mr-2" type="button" variant="neutral" @click="cancelUser()">
                            <SkipBack class="mr-1" />{{ userForm.id ? 'Cancel' : 'Back' }}
                        </Button>
                        <Button v-if="user && !user.deleted_at" type="button" variant="destructive" @click="openConfirmDelete">
                            <Trash2 class="mr-1" />Delete
                        </Button>
                        <Button v-if="user && user.deleted_at" type="button" variant="success" @click="restoreUser()" class="mr-2">
                            <ArchiveRestore class="mr-1" />Restore
                        </Button>
                        <Button v-if="user && user.deleted_at" type="button" variant="destructive" @click="forceDeleteUser()">
                            <Trash2 class="mr-1" />Force Delete
                        </Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
    <DeleteModal :show="showConfirmDelete" item_type="user" :item_id="user?.id" :name="user?.name" @delete="deleteUser" @close="closeConfirmDelete" />
</template>