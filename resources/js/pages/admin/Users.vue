<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Users as UsersIcon, Ban, Database, RotateCcw, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import AdminFilterBar from '@/components/AdminFilterBar.vue';
import AdminPager from '@/components/AdminPager.vue';
import DateRangeFilter from '@/components/DateRangeFilter.vue';
import FilterSearch from '@/components/FilterSearch.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { useListFilters } from '@/composables/useListFilters';
import { rowControl } from '@/lib/filterStyles';

interface Row {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    role: string;
    suspended: boolean;
    created_at: string;
    joined: string;
    is_employer: boolean;
    quota_bonus: number | null;
    quota_total: number | null;
}

const props = defineProps<{
    users: { data: Row[]; links: { url: string | null; label: string; active: boolean }[]; total?: number };
    filters: Record<string, string | null>;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Users', href: '/admin/users' }] } });

const { canManage, canOpen } = useAdminAccess();

const all = ['q', 'role', 'status', 'from', 'to'] as const;
const { form, countOf, clear } = useListFilters('/admin/users', all, props.filters);

const suspend = (u: Row) => {
    if (window.confirm(`Suspend ${u.name}? They will be logged out and blocked.`)) {
        router.post(`/admin/users/${u.id}/suspend`, {}, { preserveScroll: true });
    }
};
const reinstate = (u: Row) => router.post(`/admin/users/${u.id}/unsuspend`, {}, { preserveScroll: true });

const destroy = (u: Row) => {
    if (window.confirm(`Permanently delete ${u.name} (${u.phone || u.email})?\n\nThis removes their profile, KYC, jobs, applications and reviews. This CANNOT be undone.`)) {
        router.delete(`/admin/users/${u.id}`, { preserveScroll: true });
    }
};

// Extra Karigar Database contacts for one employer, in a popup.
const quotaFor = ref<Row | null>(null);
const quota = useForm({ contact_quota_bonus: 0 });
const openQuota = (u: Row) => {
    quota.clearErrors();
    quota.contact_quota_bonus = u.quota_bonus ?? 0;
    quotaFor.value = u;
};
const saveQuota = () =>
    quota.post(`/admin/users/${quotaFor.value?.id}/quota`, { preserveScroll: true, onSuccess: () => (quotaFor.value = null) });

const roleBadge: Record<string, string> = {
    worker: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
    employer: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
    admin: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
};
</script>

<template>
    <Head title="Users" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader :icon="UsersIcon" title="User Management" description="Search, suspend, or reinstate accounts" :count="users.total" />

        <AdminFilterBar :active="countOf(all)" @clear="clear">
            <FilterSearch v-model="form.q" placeholder="Name, company, phone or email…" />
            <select v-model="form.role" aria-label="Role" :class="rowControl">
                <option value="">All roles</option>
                <option value="worker">Karigar</option>
                <option value="employer">Employer</option>
                <option value="admin">Admin</option>
            </select>
            <select v-model="form.status" aria-label="Status" :class="rowControl">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
            </select>
            <DateRangeFilter v-model:from="form.from" v-model:to="form.to" label="Joined" />
        </AdminFilterBar>

        <!-- List -->
        <div class="overflow-hidden rounded-2xl border bg-card shadow-sm">
            <div v-for="u in users.data" :key="u.id" class="flex flex-col gap-2 border-b px-5 py-3.5 last:border-0 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium break-words">{{ u.name }}</span>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold capitalize" :class="roleBadge[u.role]">{{ u.role === 'worker' ? 'karigar' : u.role }}</span>
                        <span v-if="u.suspended" class="rounded-full bg-rose-500/10 px-2 py-0.5 text-xs font-semibold text-rose-600 dark:text-rose-400">Suspended</span>
                    </div>
                    <div class="text-xs break-words text-muted-foreground">{{ [u.phone, u.email].filter(Boolean).join(' · ') }} · joined {{ u.joined }}</div>
                </div>
                <div v-if="canManage" class="-ml-2.5 flex shrink-0 flex-wrap items-center gap-1 sm:ml-0">
                    <button
                        v-if="u.is_employer"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        :title="`Karigar Database contacts this employer can see: ${(u.quota_total ?? 0).toLocaleString('en-IN')}`"
                        @click="openQuota(u)"
                    >
                        <Database class="size-3.5" /> {{ (u.quota_total ?? 0).toLocaleString('en-IN') }} contacts
                    </button>
                    <button
                        v-if="!u.suspended && u.role !== 'admin'"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10 dark:text-rose-400"
                        @click="suspend(u)"
                    >
                        <Ban class="size-3.5" /> Suspend
                    </button>
                    <button
                        v-else-if="u.suspended"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-orange-600 transition hover:bg-orange-500/10 dark:text-orange-400"
                        @click="reinstate(u)"
                    >
                        <RotateCcw class="size-3.5" /> Reinstate
                    </button>
                    <button
                        v-if="u.role !== 'admin'"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10 dark:text-rose-400"
                        title="Permanently delete account"
                        @click="destroy(u)"
                    >
                        <Trash2 class="size-3.5" /> Delete
                    </button>
                </div>
            </div>
            <div v-if="users.data.length === 0" class="px-5 py-12 text-center text-sm text-muted-foreground">No users match these filters.</div>
        </div>

        <!-- Pagination -->
        <AdminPager :paginator="users" noun="users" />

        <!-- Extra database contacts for one employer -->
        <Dialog :open="quotaFor !== null" @update:open="(open: boolean) => { if (!open) quotaFor = null; }">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Karigar Database contacts</DialogTitle>
                    <DialogDescription>{{ quotaFor?.name }} can see {{ (quotaFor?.quota_total ?? 0).toLocaleString('en-IN') }} contacts now, plan and extra together.</DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="saveQuota">
                    <label class="block text-sm font-medium">
                        Extra contacts on top of the plan
                        <input v-model.number="quota.contact_quota_bonus" type="number" min="0" class="mt-1.5 w-full rounded-xl border bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500/40" />
                    </label>
                    <p v-if="quota.errors.contact_quota_bonus" class="text-xs text-rose-500">{{ quota.errors.contact_quota_bonus }}</p>
                    <p class="text-xs text-muted-foreground">
                        These count only while a plan is running. They are not AI call credits<template v-if="canOpen('ai_credits')">: <Link href="/admin/ai-credits" class="text-primary hover:underline">add those here</Link></template>.
                    </p>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <button type="button" class="rounded-lg border px-4 py-2 text-sm font-medium transition hover:bg-muted" @click="quotaFor = null">Cancel</button>
                        <button type="submit" :disabled="quota.processing" class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50">Save</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
