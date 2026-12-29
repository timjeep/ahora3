<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Settings, Shield, Building, KeyRound, HardHat } from 'lucide-vue-next';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';
import { mode as uiModeRoute } from '@/routes/ui';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { isSuperAdmin } from '@/utils/permissions';
import { wTrans } from 'laravel-vue-i18n';

const settingsLabel = wTrans('nav.settings');
const organizationLabel = wTrans('nav.organization');
const adminLabel = wTrans('nav.admin');
const logoutLabel = wTrans('nav.logout');

type Props = {
    user: User;
};

const page = usePage();
const uiMode = computed<'client' | 'contractor' | 'admin'>(() => (page.props as any).menu?.mode ?? 'client');
const menuRoles = computed(() => (page.props as any).menu?.roles ?? []);

// Extract short type from full class name (e.g., "App\Models\Surveyor" -> "surveyor")
const getShortType = (roleableType: string): string => {
    const basename = roleableType.split('\\').pop() || '';
    return basename.toLowerCase();
};

// Get icon component for roleable type
const getIcon = (roleableType: string) => {
    const shortType = getShortType(roleableType);
    if (shortType === 'client') return KeyRound;
    if (shortType === 'contractor') return HardHat;
    return Building; // default
};

const setUiMode = (mode: string, roleableType?: string, roleableId?: string) => {
    //console.log('Setting UI mode to:', mode);
    if ((mode !== 'surveyor') && (mode !== 'client') && (mode !== 'contractor') && (mode !== 'supplier') && (mode !== 'admin')) {
        console.error('Invalid UI mode:', mode);
        return;
    }
    router.post(
        uiModeRoute(),
        { mode, roleableType: roleableType ?? null, roleableId: roleableId ?? null },
        {
            preserveScroll: true,
        },
    );
};

const handleLogout = () => {
    router.flushAll();
};

defineProps<Props>();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                {{ settingsLabel }}
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <template v-if="menuRoles.length > 1 || (isSuperAdmin() && menuRoles.length > 0)">
        <DropdownMenuSeparator />
        <DropdownMenuLabel class="px-2 py-1.5 text-xs text-muted-foreground">
            {{ organizationLabel }}
        </DropdownMenuLabel>
        <DropdownMenuGroup>
            <DropdownMenuItem
                v-for="role in menuRoles"
                :key="role.roleable_id"
                :class="role.active ? 'bg-accent text-accent-foreground' : ''"
                @click="setUiMode(getShortType(role.roleable_type), role.roleable_type, role.roleable_id)"
            >
                <component :is="getIcon(role.roleable_type)" class="mr-2 h-4 w-4" />
                {{ role.roleable_name }}
            </DropdownMenuItem>
            <DropdownMenuItem
                v-if="isSuperAdmin()"
                :class="uiMode === 'admin' ? 'bg-accent text-accent-foreground' : ''"
                @click="setUiMode('admin')"
            >
                <Shield class="mr-2 h-4 w-4" />
                {{ adminLabel }}
            </DropdownMenuItem>
        </DropdownMenuGroup>
    </template>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            {{ logoutLabel }}
        </Link>
    </DropdownMenuItem>
</template>
