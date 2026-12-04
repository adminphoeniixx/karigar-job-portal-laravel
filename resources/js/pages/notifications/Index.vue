<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Bell, CheckCheck } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import PageHeader from '@/components/PageHeader.vue';

const { t } = useI18n();

interface Notification {
    id: string;
    data: { message?: string; url?: string; type?: string };
    title: string | null;
    // In the page's language (App\Support\NotificationText), like the app.
    message: string;
    read_at: string | null;
    created_at: string;
}

defineProps<{
    alerts: { data: Notification[]; links: { url: string | null; label: string; active: boolean }[] };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Notifications', href: '/notifications' }] } });

const open = (n: Notification) => {
    router.post(`/notifications/${n.id}/read`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            if (n.data.url) router.visit(n.data.url);
        },
    });
};

const markAll = () => router.post('/notifications/read-all', {}, { preserveScroll: true });

// Only 20 a page: the rest were out of reach (QA 4 Dec 2026).
const go = (url: string | null) => url && router.visit(url, { preserveScroll: false });
</script>

<template>
    <Head :title="t('notificationsPage.title')" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader :icon="Bell" :title="t('notificationsPage.title')" :description="t('notificationsPage.description')">
            <template #action>
                <button class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold transition hover:bg-muted" @click="markAll">
                    <CheckCheck class="size-4" /> {{ t('notificationsPage.markAll') }}
                </button>
            </template>
        </PageHeader>

        <div v-if="alerts.data.length" class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <button
                v-for="n in alerts.data"
                :key="n.id"
                class="flex w-full items-start gap-3 border-b px-5 py-4 text-left transition last:border-0 hover:bg-muted/40"
                :class="!n.read_at && 'bg-orange-500/[0.04]'"
                @click="open(n)"
            >
                <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="n.read_at ? 'bg-transparent' : 'bg-orange-500'"></span>
                <div class="min-w-0 flex-1">
                    <p v-if="n.title" class="text-sm font-semibold">{{ n.title }}</p>
                    <p class="text-sm" :class="n.title ? 'text-muted-foreground' : !n.read_at && 'font-medium'">{{ n.message || n.data.message || t('notificationsPage.fallback') }}</p>
                    <p class="mt-0.5 text-xs text-muted-foreground">{{ n.created_at }}</p>
                </div>
            </button>
        </div>

        <div v-else class="rounded-2xl border bg-card px-5 py-16 text-center shadow-sm">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-muted text-muted-foreground"><Bell class="size-7" /></div>
            <p class="mt-4 font-medium">{{ t('notificationsPage.emptyTitle') }}</p>
            <p class="mt-1 text-sm text-muted-foreground">{{ t('notificationsPage.emptyBody') }}</p>
        </div>

        <div v-if="alerts.data.length && alerts.links.length > 3" class="flex flex-wrap items-center justify-center gap-1">
            <button
                v-for="link in alerts.links"
                :key="link.label"
                :disabled="!link.url"
                class="min-w-9 rounded-lg border px-3 py-1.5 text-sm transition disabled:opacity-40"
                :class="link.active ? 'border-orange-500 bg-orange-500/10 font-semibold text-orange-600 dark:text-orange-300' : 'hover:bg-muted'"
                @click="go(link.url)"
                v-html="link.label"
            />
        </div>
    </div>
</template>
