<template>
    <div class="flex-1 flex flex-col gap-2 bg-gray-100 border-r border-r-gray-300 min-w-0 z-10">
        <EnvironmentDropdown :environment="environment" :environments="environments()" />
        <div class="flex-1 flex flex-col px-2 gap-0.5">
            <Link
                v-for="item in items"
                :key="item.name"
                :href="getUrlFromItem(item)"
                :class="[
                    'w-full py-2 px-2 rounded-lg cursor-pointer flex flex-row items-center gap-2 transition-all duration-300',
                    isActiveRoute(item.route)
                        ? 'bg-primary hover:bg-secondary text-white'
                        : 'text-gray-800 hover:bg-gray-200'
                ]"
            >
                <component
                    :is="item.icon"
                    :class="[
                        'size-4',
                    ]"
                />
                <span class="text-sm">{{ item.label }}</span>
            </Link>
        </div>
    </div>
</template>

<script>
import {
    LayoutDashboard,
    ShieldX,
    ScrollText,
    FolderCog,
    Bug,
    Activity,
    Terminal,
    Clock,
    Database,
    Bell,
    Mail,
    Archive,
    ExternalLink,
    ChevronsUpDown,
    Users,
    Workflow
} from 'lucide-vue-next';
import {Link, router, usePage} from "@inertiajs/vue3";
import EnvironmentDropdown from "@/Layouts/Web/Components/EnvironmentDropdown.vue";

export default {
    name: "EnvironmentSidebar",
    components: {
        Link,
        EnvironmentDropdown,
        ChevronsUpDown,
        LayoutDashboard, ShieldX, ScrollText, FolderCog, Bug, Activity, Terminal, Clock, Database, Bell, Mail, Archive, ExternalLink, Users, Workflow},
    props: {
        environment: Object,
    },
    data() {
        return {
            items: [
                {
                    name: 'dashboard',
                    label: 'Dashboard',
                    icon: 'LayoutDashboard',
                    route: 'environment.dashboard',
                    href: '/dashboard'
                },
                // {
                //     name: 'issues',
                //     label: 'Issues',
                //     icon: 'ShieldX',
                //     route: 'environment.issues*',
                //     href: '/issues'
                // },
                {
                    name: 'requests',
                    label: 'Requests',
                    icon: 'Activity',
                    route: 'environment.requests*',
                    href: '/requests'
                },
                {
                    name: 'jobs',
                    label: 'Jobs',
                    icon: 'Workflow',
                    route: 'environment.jobs*',
                    href: '/jobs'
                },
                {
                    name: 'commands',
                    label: 'Commands',
                    icon: 'Terminal',
                    route: 'environment.commands*',
                    href: '/commands'
                },
                {
                    name: 'tasks',
                    label: 'Scheduled Tasks',
                    icon: 'Clock',
                    route: 'environment.tasks*',
                    href: '/tasks'
                },
                {
                    name: 'exceptions',
                    label: 'Exceptions',
                    icon: 'Bug',
                    route: 'environment.exceptions*',
                    href: '/exceptions'
                },
                {
                    name: 'queries',
                    label: 'Queries',
                    icon: 'Database',
                    route: 'environment.queries*',
                    href: '/queries'
                },
                {
                    name: 'notifications',
                    label: 'Notifications',
                    icon: 'Bell',
                    route: 'environment.notifications*',
                    href: '/notifications'
                },
                {
                    name: 'mail',
                    label: 'Mail',
                    icon: 'Mail',
                    route: 'environment.mail*',
                    href: '/mail'
                },
                {
                    name: 'cache',
                    label: 'Cache',
                    icon: 'Archive',
                    route: 'environment.cache*',
                    href: '/cache'
                },
                {
                    name: 'outgoing-requests',
                    label: 'Outgoing Requests',
                    icon: 'ExternalLink',
                    route: 'environment.outgoing-requests*',
                    href: '/outgoing-requests'
                },
                {
                    name: 'logs',
                    label: 'Logs',
                    icon: 'ScrollText',
                    route: 'environment.logs*',
                    href: '/logs'
                },
                {
                    name: 'users',
                    label: 'Users',
                    icon: 'Users',
                    route: 'environment.users*',
                    href: '/users'
                },
                {
                    name: 'settings',
                    label: 'Settings',
                    icon: 'FolderCog',
                    route: 'environment.settings*',
                    href: '/settings'
                },
            ]
        }
    },
    methods: {
        environments() {
            return usePage().props.auth.environments;
        },
        isActiveRoute(routeName) {
            const currentRoute = usePage().props.route;

            if (routeName.includes('*')) {
                const prefix = routeName.replace('*', '');
                return currentRoute.startsWith(prefix);
            }

            return currentRoute === routeName;
        },
        getUrlFromItem(item) {
            return '/environment/' + this.environment.id + item.href;
        },
    }
}
</script>
