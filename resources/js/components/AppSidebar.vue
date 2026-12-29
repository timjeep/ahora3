<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LayoutGrid, LayoutTemplate, ClipboardList, Receipt, Settings, Coins } from 'lucide-vue-next';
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
import type { NavItem } from '@/types';
import policyRoutes from '@/routes/policies';
import { usePage } from '@inertiajs/vue3';
import { Send, View, Handshake, Cookie, Eraser, Copyright, Users, BookUser, HardHat, MapPin, KeyRound, Toolbox, Hammer, Image as ImageIcon } from 'lucide-vue-next';
import adminUser from '@/routes/admin/user';
import adminRole from '@/routes/admin/role';
import contractorRoutes from '@/routes/contractor';
import clientRoutes from '@/routes/client';
import userRoutes from '@/routes/user';
import siteRoutes from '@/routes/site';
import { computed } from 'vue';
import { hasPermission } from '@/utils/permissions';
import { wTrans } from 'laravel-vue-i18n';

const navLabel = (key: string) => wTrans(`nav.${key}`);

const labels = {
    dashboard: navLabel('dashboard'),
    admin: navLabel('admin'),
    organization: navLabel('organization'),
    users: navLabel('users'),
    team: navLabel('team'),
    roles: navLabel('roles'),
    sites: navLabel('sites'),
    clients: navLabel('clients'),
    contractors: navLabel('contractors'),
    forms: navLabel('forms'),
    tasks: navLabel('tasks'),
    task_builder: navLabel('task_builder'),
    report_formats: navLabel('report_formats'),
    templates: navLabel('templates'),
    jobs: navLabel('jobs'),
    my_jobs: navLabel('my_jobs'),
    invoices: navLabel('invoices'),
    settings: navLabel('settings'),
    currencies: navLabel('currencies'),
    media: navLabel('media'),
    contact_us: navLabel('contact_us'),
    privacy_policy: navLabel('privacy_policy'),
    terms_of_service: navLabel('terms_of_service'),
    cookies_policy: navLabel('cookies_policy'),
    data_deletion_policy: navLabel('data_deletion_policy'),
    copyright: navLabel('copyright'),
};

const adminNavItems = computed<NavItem[]>(() => [
    {
        title: labels.dashboard.value,
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: labels.contractors.value,
        href: '/admin/contractors',
        icon: HardHat,
        routePattern: 'admin.contractor',
    },
    {
        title: labels.clients.value,
        href: '/admin/clients',
        icon: KeyRound,
        routePattern: 'admin.client',
    },
    {
        title: labels.settings.value,
        href: '/admin/settings',
        icon: Settings,
        routePattern: 'setting',
        children: [
            {
                title: labels.settings.value,
                href: '/admin/settings',
                icon: Settings,
                routePattern: 'setting',
            },
            {
                title: labels.currencies.value,
                href: '/admin/currencies',
                icon: Coins,
                routePattern: 'currency',
            },
        ],
    },
    {
        title: labels.media.value,
        href: '/admin/media',
        icon: ImageIcon,
    },
    {
        title: labels.users.value,
        href: adminUser.list.url(),
        icon: Users,
        routePattern: 'user',
        children: [
            {
                title: labels.users.value,
                href: adminUser.list.url(),
                icon: Users,
                routePattern: 'user',
            },
            {
                title: labels.roles.value,
                href: adminRole.list.url(),
                icon: BookUser,
                routePattern: 'role',
            },
        ],
    },
    {
        title: labels.forms.value,
        href: '/forms',
        icon: LayoutTemplate,
        routePattern: 'form',
    },
]);

const contractorNavItems = computed<NavItem[]>(() => [
    {
        title: labels.dashboard.value,
        href: contractorRoutes.dashboard.url(),
        icon: LayoutGrid,
        routePattern: 'contractor.dashboard',
        permission: 'contractor.dashboard.view',
    },
    {
        title: labels.organization.value,
        href: contractorRoutes.show.url(),
        icon: HardHat,
        routePattern: ['contractor.show', 'contractor.edit'],
        permission: 'contractor.contractor.edit',
    },
    {
        title: labels.team.value,
        href: userRoutes.list.url(),
        icon: Users,
        routePattern: 'user',
        permission: 'contractor.user.view',
    },
    {
        title: labels.clients.value,
        href: '/contractor/clients',
        icon: KeyRound,
        routePattern: 'contractor.client',
        permission: 'contractor.client.view',
    },
    {
        title: labels.sites.value,
        href: siteRoutes.list.url(),
        icon: MapPin,
        routePattern: ['site', 'building'],
        permission: 'contractor.site.view',
    },
    {
        title: labels.task_builder.value,
        href: '/tasks',
        icon: LayoutTemplate,
        permission: 'contractor.form.view',
        children: [
            {
                title: labels.tasks.value,
                href: '/tasks',
                icon: ClipboardList,
                routePattern: 'task',
                permission: 'contractor.form.view',
            },
            {
                title: labels.report_formats.value,
                href: '/report-formats',
                icon: LayoutTemplate,
                routePattern: 'report-format',
                permission: 'contractor.form.view',
            },
        ],
    },
    {
        title: labels.jobs.value,
        href: '/jobs',
        icon: Toolbox,
        routePattern: 'job',
        permission: 'contractor.job.view',
    },
    {
        title: labels.my_jobs.value,
        href: '/jobs/mine',
        icon: Hammer,
        routePattern: 'job.mine',
        permission: 'contractor.job.do',
    },
    {
        title: labels.invoices.value,
        href: '/invoices',
        icon: Receipt,
        routePattern: 'invoice',
        permission: 'contractor.invoice.view',
    },
]);

const clientNavItems = computed<NavItem[]>(() => [
    {
        title: labels.dashboard.value,
        href: clientRoutes.dashboard.url(),
        icon: LayoutGrid,
        routePattern: 'client.dashboard',
        permission: 'client.dashboard.view',
    },
    {
        title: labels.organization.value,
        href: clientRoutes.show.url(),
        icon: KeyRound,
        routePattern: ['client.show', 'client.edit'],
        permission: 'client.client.edit',
    },
    {
        title: labels.team.value,
        href: userRoutes.list.url(),
        icon: Users,
        routePattern: 'user',
        permission: 'client.user.view',
    },
    {
        title: labels.sites.value,
        href: siteRoutes.list.url(),
        icon: MapPin,
        routePattern: ['site', 'building'],
        permission: 'client.site.view',
    },
    {
        title: labels.jobs.value,
        href: '/jobs',
        icon: Toolbox,
        routePattern: 'job',
        permission: 'client.job.view',
    },
    {
        title: labels.invoices.value,
        href: '/invoices',
        icon: Receipt,
        routePattern: 'invoice',
        permission: 'client.invoice.view',
    },
]);

const page = usePage();
const user = page.props.auth.user;
const debug = page.props.debug ?? false;

const footerNavItems = computed<NavItem[]>(() => [
    {
        title: labels.contact_us.value,
        href: policyRoutes.contact.url(),
        icon: Send,
        routePattern: 'policy.contact',
    },
    {
        title: labels.privacy_policy.value,
        href: policyRoutes.privacy.url(),
        icon: View,
        routePattern: 'policy.privacy',
    },
    {
        title: labels.terms_of_service.value,
        href: policyRoutes.terms.url(),
        icon: Handshake,
        routePattern: 'policy.terms',
    },
    {
        title: labels.cookies_policy.value,
        href: policyRoutes.cookies.url(),
        icon: Cookie,
        routePattern: 'policy.cookies',
    },
    {
        title: labels.data_deletion_policy.value,
        href: policyRoutes.dataDeletion.url(),
        icon: Eraser,
        routePattern: 'policy.dataDeletion',
    },
    {
        title: labels.copyright.value + ` © ${new Date().getFullYear()}`,
        href: '#',
        icon: Copyright,
        routePattern: 'policy.copyright',
    },
]);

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

function visibleNavItem(item: NavItem): NavItem | null {
    if (item.children?.length) {
        const children = item.children.filter(itemVisible);
        if (children.length === 0) {
            return null;
        }

        return { ...item, children };
    }

    return itemVisible(item) ? item : null;
}

const modeNavItems = {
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
    const baseItems = modeNavItems[uiMode.value as keyof typeof modeNavItems]?.value ?? [];
    return baseItems.flatMap((item) => {
        const visible = visibleNavItem(item);
        return visible ? [visible] : [];
    });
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
            <NavMain v-if="usePage().props.auth.user" :items="navItems" :title="uiMode === 'admin' ? labels.admin.value : roleableName" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser v-if="user" />
            <NavLogin v-else />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
