<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LayoutGrid, LayoutTemplate } from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import NavLogin from '@/components/NavLogin.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { prototype as reportBuilderPrototype } from '@/routes/report-builder';
import type { NavItem } from '@/types';
import policyRoutes from '@/routes/policies';
import { usePage } from '@inertiajs/vue3';
import { Send, View, Handshake, Cookie, Eraser, Copyright, Users, BookUser, HardHat, MapPin, KeyRound, Toolbox, Hammer } from 'lucide-vue-next';
import adminUser from '@/routes/admin/user';
import adminRole from '@/routes/admin/role';
import contractorRoutes from '@/routes/contractor';
import clientRoutes from '@/routes/client';
import userRoutes from '@/routes/user';
import siteRoutes from '@/routes/site';
import { computed } from 'vue';
import { hasPermission } from '@/utils/permissions';
import { trans } from 'laravel-vue-i18n';

const adminNavItems: NavItem[] = [
    {
        title: trans('nav.dashboard'),
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: trans('nav.users'),
        href: adminUser.list.url(),
        icon: Users,
        routePattern: 'user',
    },
    {
        title: trans('nav.roles'),
        href: adminRole.list.url(),
        icon: BookUser,
        routePattern: 'role',
    },
    {
        title: trans('nav.report_builder'),
        href: reportBuilderPrototype.url(),
        icon: LayoutTemplate,
    },
];

const contractorNavItems: NavItem[] = [
    {
        title: trans('nav.dashboard'),
        href: contractorRoutes.dashboard.url(),
        icon: LayoutGrid,
        routePattern: 'contractor.dashboard',
        permission: 'contractor.dashboard.view',
    },
    {
        title: trans('nav.organization'),
        href: contractorRoutes.edit.url(),
        icon: HardHat,
        routePattern: 'contractor.edit',
        permission: 'contractor.contractor.edit',
    },
    {
        title: trans('nav.users'),
        href: userRoutes.list.url(),
        icon: Users,
        routePattern: 'user',
        permission: 'contractor.user.view',
    },
    {
        title: trans('nav.sites'),
        href: siteRoutes.list.url(),
        icon: MapPin,
        routePattern: ['site', 'building'],
        permission: 'contractor.site.view',
    },/*
    {
        title: trans('nav.clients'),
        href: contractorRoutes.client.list.url(),
        icon: KeyRound,
        routePattern: 'connection.client',
        permission: 'contractor.client.view',
    },
    {
        title: trans('nav.jobs'),
        href: jobRoutes.list.url(),
        icon: Toolbox,
        routePattern: 'job',
        permission: 'contractor.job.view',
    },
    {
        title: trans('nav.my_jobs'),
        href: contractorRoutes.work.list.url(),
        icon: Hammer,
        routePattern: 'contractor.work',
        permission: 'contractor.job.do',
    },*/
];

const clientNavItems: NavItem[] = [
    {
        title: trans('nav.dashboard'),
        href: clientRoutes.dashboard.url(),
        icon: LayoutGrid,
        routePattern: 'client.dashboard',
        permission: 'client.dashboard.view',
    },
    {
        title: trans('nav.organization'),
        href: clientRoutes.edit.url(),
        icon: KeyRound,
        routePattern: 'client.edit',
        permission: 'client.client.edit',
    },
    {
        title: trans('nav.users'),
        href: userRoutes.list.url(),
        icon: Users,
        routePattern: 'user',
        permission: 'client.user.view',
    },
    {
        title: trans('nav.sites'),
        href: siteRoutes.list.url(),
        icon: MapPin,
        routePattern: ['site', 'building'],
        permission: 'client.site.view',
    },
];

const page = usePage();
const user = page.props.auth.user;
const debug = page.props.debug ?? false;

const footerNavItems: NavItem[] = [
    {
        title: trans('nav.contact_us'),
        href: policyRoutes.contact.url(),
        icon: Send,
        routePattern: 'policy.contact',
    },
    {
        title: trans('nav.privacy_policy'),
        href: policyRoutes.privacy.url(),
        icon: View,
        routePattern: 'policy.privacy',
    },
    {
        title: trans('nav.terms_of_service'),
        href: policyRoutes.terms.url(),
        icon: Handshake,
        routePattern: 'policy.terms',
    },
    {
        title: trans('nav.cookies_policy'),
        href: policyRoutes.cookies.url(),
        icon: Cookie,
        routePattern: 'policy.cookies',
    },
    {
        title: trans('nav.data_deletion_policy'),
        href: policyRoutes.dataDeletion.url(),
        icon: Eraser,
        routePattern: 'policy.dataDeletion',
    },
    {
        title: trans('nav.copyright') + ` © ${new Date().getFullYear()}`,
        href: '#',
        icon: Copyright,
        routePattern: 'policy.copyright',
    },
];

const authUser = computed(() => usePage().props.auth.user);
const menuRoles = computed(() => (usePage().props as any).menu?.roles ?? []);
const roleableName = computed<string>(() => {
    console.log('menuRoles', menuRoles.value);
    const activeRole = menuRoles.value.find((role: any) => role.active === true);
    if (activeRole?.roleable_name) {
        return activeRole.roleable_name;
    }
    return (usePage().props as any).menu?.roleable_name ?? 'Unknown';
});
const uiMode = computed<string>(() => (usePage().props as any).menu?.mode);
console.log('roleableName', roleableName.value);
function itemVisible(item: NavItem): boolean {
    if (!item.permission) return true;
    const perms = Array.isArray(item.permission) ? item.permission : [item.permission];
    return perms.some((p) => hasPermission(p));
}

const modeNavItems: Record<string, NavItem[]> = {
    admin: adminNavItems,
    client: clientNavItems,
    contractor: contractorNavItems,
};

const navItems = computed<NavItem[]>(() => {
    // Skip permission checks when no user (e.g. login page) - NavMain is hidden anyway
    if (debug) console.log('authUser', authUser.value);
    if (!authUser.value) return [];
    if (debug) console.log('uiMode', uiMode.value);
    if (debug) console.log('modeNavItems', modeNavItems);
    const baseItems = modeNavItems[uiMode.value] ?? [];
    return baseItems.filter(itemVisible);
});

</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain v-if="usePage().props.auth.user" :items="navItems" :title="uiMode === 'admin' ? trans('nav.admin') : roleableName" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser v-if="user" />
            <NavLogin v-else />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
