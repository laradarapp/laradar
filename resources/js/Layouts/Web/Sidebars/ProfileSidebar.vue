<template>
    <div class="flex-1 flex flex-col gap-2 bg-gray-100 border-r border-r-gray-300 min-w-0">
        <div class="h-14 px-3 border-b border-b-gray-300 text-sm flex flex-col justify-center min-w-0">
            <span class="font-semibold text-gray-700 truncate">{{ user.name }}</span>
            <span class="text-xs text-gray-500 truncate">{{ user.email }}</span>
        </div>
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
    UserPen, LockKeyhole, Fingerprint
} from 'lucide-vue-next';
import {Link, router, usePage} from "@inertiajs/vue3";

export default {
    name: "EnvironmentSidebar",
    components: {
        Link,
        UserPen, LockKeyhole, Fingerprint},
    props: {
        environment: Object,
    },
    data() {
        return {
            items: [
                {
                    name: 'profile',
                    label: 'My Profile',
                    icon: 'UserPen',
                    route: 'profile.settings',
                    href: '/'
                },
                {
                    name: 'password',
                    label: 'Change Password',
                    icon: 'LockKeyhole',
                    route: 'profile.password',
                    href: '/password'
                },
                {
                    name: 'password',
                    label: '2FA Setup',
                    icon: 'Fingerprint',
                    route: 'profile.2fa',
                    href: '/2fa'
                },
            ]
        }
    },
    methods: {
        isActiveRoute(routeName) {
            const currentRoute = usePage().props.route;

            if (routeName.includes('*')) {
                const prefix = routeName.replace('*', '');
                return currentRoute.startsWith(prefix);
            }

            return currentRoute === routeName;
        },
        getUrlFromItem(item) {
            return '/profile' + item.href;
        },
    },
    computed: {
        user() {
            return usePage().props.auth.user;
        },
    }
}
</script>
