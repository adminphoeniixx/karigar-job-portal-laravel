<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { LogOut, Monitor, Smartphone } from '@lucide/vue';
import Heading from '@/components/Heading.vue';

// The apps' "Login & security → device sessions" on the web (QA 17 Dec 2026).
const props = defineProps<{
    apps: { id: number; device: string; last_used_ago: string | null; signed_in: string | null }[];
    browsers: { id: string; browser: string; ip: string | null; current: boolean; last_active_ago: string }[];
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Devices', href: '/settings/devices' }] } });

const signOutApp = (id: number, name: string) => {
    if (window.confirm(`Sign "${name}" out of the app?`)) router.delete(`/settings/devices/app/${id}`, { preserveScroll: true });
};
const signOutBrowser = (id: string, name: string) => {
    if (window.confirm(`Sign ${name} out of the website?`)) router.delete(`/settings/devices/browser/${id}`, { preserveScroll: true });
};
const signOutAllApps = () => {
    if (window.confirm(`Sign all ${props.apps.length} phones out of the app?`)) {
        router.delete('/settings/devices/app', { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Devices" />

    <h1 class="sr-only">Devices</h1>

    <div class="space-y-8">
        <div class="space-y-4">
            <div class="flex items-start justify-between gap-4">
                <Heading variant="small" title="Phones signed in to the app" description="Lost a phone or sold it? Sign it out here; it will ask for an OTP again." />
                <button v-if="apps.length > 1" type="button" class="shrink-0 text-xs font-semibold text-rose-600 hover:underline" @click="signOutAllApps">Sign out all</button>
            </div>
            <p v-if="apps.length === 0" class="rounded-xl border px-4 py-6 text-center text-sm text-muted-foreground">No phone is signed in to the app.</p>
            <div v-for="a in apps" :key="a.id" class="flex items-center gap-3 rounded-xl border px-4 py-3">
                <Smartphone class="size-5 shrink-0 text-muted-foreground" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium">{{ a.device || 'Phone' }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ a.last_used_ago ? `Last used ${a.last_used_ago}` : 'Not used yet' }}<template v-if="a.signed_in"> · signed in {{ a.signed_in }}</template>
                    </p>
                </div>
                <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-500/10" @click="signOutApp(a.id, a.device || 'Phone')">
                    <LogOut class="size-3.5" /> Sign out
                </button>
            </div>
        </div>

        <div v-if="browsers.length" class="space-y-4">
            <Heading variant="small" title="Browsers signed in to the website" />
            <div v-for="b in browsers" :key="b.id" class="flex items-center gap-3 rounded-xl border px-4 py-3">
                <Monitor class="size-5 shrink-0 text-muted-foreground" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium">
                        {{ b.browser }}
                        <span v-if="b.current" class="ml-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">This browser</span>
                    </p>
                    <p class="text-xs text-muted-foreground">{{ b.ip }} · active {{ b.last_active_ago }}</p>
                </div>
                <button
                    v-if="!b.current"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-500/10"
                    @click="signOutBrowser(b.id, b.browser)"
                >
                    <LogOut class="size-3.5" /> Sign out
                </button>
            </div>
        </div>
    </div>
</template>
