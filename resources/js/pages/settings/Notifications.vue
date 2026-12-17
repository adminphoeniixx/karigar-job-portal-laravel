<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { BellRing, Briefcase, MessageSquare, Users } from '@lucide/vue';
import { computed, reactive } from 'vue';
import Heading from '@/components/Heading.vue';

// The apps' Settings → alert switches on the web (17 Dec 2026). Off: no phone
// push and no email for it; it still shows in Notifications.
type Key = 'applicant_alerts' | 'job_alerts' | 'message_alerts';

const props = defineProps<{
    role: 'worker' | 'employer';
    preferences: Record<Key, boolean>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Notifications', href: '/settings/notifications' }] } });

const state = reactive({ ...props.preferences });

const rows = computed(() => [
    props.role === 'worker'
        ? { key: 'job_alerts' as Key, icon: Briefcase, title: 'Job alerts', body: 'New jobs that match your work, near you.' }
        : { key: 'applicant_alerts' as Key, icon: Users, title: 'New applicants', body: 'When a karigar applies to one of your jobs.' },
    { key: 'message_alerts' as Key, icon: MessageSquare, title: 'Messages', body: props.role === 'worker' ? 'When an employer sends you a message.' : 'When a karigar sends you a message.' },
]);

const toggle = (key: Key) => {
    const before = state[key];
    state[key] = !before;
    router.patch('/settings/notifications', { [key]: state[key] }, {
        preserveScroll: true,
        onError: () => (state[key] = before),
    });
};
</script>

<template>
    <Head title="Notifications" />

    <h1 class="sr-only">Notifications</h1>

    <div class="space-y-6">
        <Heading variant="small" title="Alerts" description="Choose what we tell you about on your phone and by email. Everything still shows in Notifications." />

        <div class="divide-y rounded-xl border">
            <div v-for="row in rows" :key="row.key" class="flex items-center gap-4 px-4 py-4">
                <component :is="row.icon" class="size-5 shrink-0 text-orange-600" />
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-semibold">{{ row.title }}</div>
                    <div class="text-xs text-muted-foreground">{{ row.body }}</div>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="state[row.key]"
                    :aria-label="row.title"
                    class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                    :class="state[row.key] ? 'bg-primary' : 'bg-muted-foreground/30'"
                    @click="toggle(row.key)"
                >
                    <span class="inline-block size-5 rounded-full bg-white shadow transition" :class="state[row.key] ? 'translate-x-5' : 'translate-x-0.5'" />
                </button>
            </div>
        </div>

        <p class="flex items-start gap-2 text-xs text-muted-foreground">
            <BellRing class="mt-0.5 size-4 shrink-0" />
            The same switches as in the app's Settings: a change here holds there too.
        </p>
    </div>
</template>
