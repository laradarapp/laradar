<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { LogOut, Monitor, Moon, Settings, Sun } from '@lucide/vue';
import { choice, chooseTheme } from '@/composables/theme.js';
import { useMenu } from '@/composables/useMenu.js';

const props = defineProps({
    name: { type: String, required: true },
    email: { type: String, required: true },
});

const { isOpen, close, closeWithKey, closeWhenLeft, toggle } = useMenu();

const initial = computed(() => [...props.name.trim()][0]?.toUpperCase());

const themes = [
    { name: 'light', label: 'Light', icon: Sun },
    { name: 'dark', label: 'Dark', icon: Moon },
    { name: 'system', label: 'System', icon: Monitor },
];
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="closeWithKey" @focusout="closeWhenLeft">
        <button
            ref="button"
            type="button"
            class="flex size-8 items-center justify-center rounded-full bg-rail-active text-xs font-semibold text-rail-ink"
            :aria-expanded="isOpen"
            :aria-label="`Account menu for ${name}`"
            :title="name"
            @click="toggle"
        >
            {{ initial }}
        </button>
        <div
            v-if="isOpen"
            class="absolute bottom-0 left-full z-10 ml-5 w-64 rounded-lg border border-line bg-surface text-[13px] text-ink shadow-lg"
        >
            <div class="flex items-center gap-3 p-3">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-nav-active text-sm font-semibold"
                    aria-hidden="true"
                    >{{ initial }}</span
                >
                <div class="min-w-0 leading-tight">
                    <p class="truncate font-semibold" :title="name">{{ name }}</p>
                    <p class="mt-0.5 truncate text-xs text-ink-muted" :title="email">{{ email }}</p>
                </div>
            </div>
            <!-- Choosing leaves the menu open, so that the effect is seen. -->
            <div role="group" aria-label="Theme" class="flex gap-1 border-t border-line p-1.5">
                <button
                    v-for="{ name: theme, label, icon } in themes"
                    :key="theme"
                    type="button"
                    class="flex h-8 flex-1 items-center justify-center rounded-md -outline-offset-2"
                    :class="theme === choice ? 'bg-nav-active text-ink' : 'text-ink-muted hover:text-ink'"
                    :aria-label="label"
                    :aria-pressed="theme === choice"
                    :title="label"
                    @click="chooseTheme(theme)"
                >
                    <component :is="icon" class="size-4" :stroke-width="1.8" aria-hidden="true" />
                </button>
            </div>
            <div class="border-t border-line p-1.5">
                <!-- The layout stays when a link opens the next page, so the menu has to close itself. -->
                <Link
                    href="/profile"
                    class="flex h-8 items-center gap-2.5 rounded-md px-2 -outline-offset-2 hover:bg-nav-active"
                    @click="close"
                >
                    <Settings class="size-4 text-ink-muted" :stroke-width="1.8" aria-hidden="true" />
                    Settings
                </Link>
            </div>
            <div class="border-t border-line p-1.5">
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="flex h-8 w-full items-center gap-2.5 rounded-md px-2 text-left -outline-offset-2 hover:bg-nav-active"
                >
                    <LogOut class="size-4 text-ink-muted" :stroke-width="1.8" aria-hidden="true" />
                    Log out
                </Link>
            </div>
        </div>
    </div>
</template>
