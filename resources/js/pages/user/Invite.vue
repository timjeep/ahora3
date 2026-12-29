<script setup>
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps({
    name: { type: String, default: '' },
    roles: { type: Object, default: () => ({}) },
});

const form = useForm({
    email: '',
    role_id: '',
});

const roleOptions = computed(() => Object.entries(props.roles).map(([id, label]) => ({ id, label })));

function submit() {
    form.post('/user/invite');
}
</script>

<template>
    <AppLayout title="Invite user">
        <Head title="Invite user" />
        <form class="mx-auto flex max-w-xl flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-semibold">Invite someone to {{ name }}</h1>
            <div>
                <Label for="email">Email</Label>
                <Input id="email" v-model="form.email" type="email" />
                <p v-if="form.errors.email" class="text-destructive text-sm">{{ form.errors.email }}</p>
            </div>
            <div>
                <Label for="role">Role</Label>
                <select id="role" v-model="form.role_id" class="border-input bg-background w-full rounded-md border px-3 py-2 text-sm">
                    <option value="">Select a role</option>
                    <option v-for="role in roleOptions" :key="role.id" :value="role.id">{{ role.label }}</option>
                </select>
                <p v-if="form.errors.role_id" class="text-destructive text-sm">{{ form.errors.role_id }}</p>
            </div>
            <div class="flex gap-2">
                <Button type="button" variant="outline" @click="router.visit('/users')">Back</Button>
                <Button type="submit" :disabled="form.processing">Send invitation</Button>
            </div>
        </form>
    </AppLayout>
</template>
