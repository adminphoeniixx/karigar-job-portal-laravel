<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { KeyRound, Plus, UserCog } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminAccess } from '@/composables/useAdminAccess';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

interface AdminRow {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    role: { id: number; name: string; is_super: boolean } | null;
    suspended: boolean;
    is_self: boolean;
    can_change: boolean;
    created_at: string | null;
    two_factor: boolean;
}

interface RoleOption {
    id: number;
    name: string;
    description: string | null;
    is_super: boolean;
    can_give: boolean;
}

const props = defineProps<{
    admins: AdminRow[];
    roles: RoleOption[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin team', href: '/admin/team' }] },
});

const { canManage } = useAdminAccess();

const add = useForm<{ name: string; email: string; phone: string; admin_role_id: number | null }>({
    name: '',
    email: '',
    phone: '',
    admin_role_id: null,
});

// The add form opens from the header button, in a dialog, so the list comes first.
const addOpen = ref(false);

const addAdmin = () => {
    add.post('/admin/team', {
        preserveScroll: true,
        onSuccess: () => {
            add.reset();
            addOpen.value = false;
        },
    });
};

// The role each admin is about to be given, before they press Save.
const pending = ref<Record<number, number>>({});

const saveRole = (admin: AdminRow) => {
    const roleId = pending.value[admin.id];

    if (roleId === undefined || roleId === admin.role?.id) {
        return;
    }

    router.patch(`/admin/team/${admin.id}/role`, { admin_role_id: roleId }, {
        preserveScroll: true,
        onFinish: () => delete pending.value[admin.id],
    });
};

const act = (admin: AdminRow, action: 'reset-link' | 'suspend' | 'unsuspend') => {
    router.post(`/admin/team/${admin.id}/${action}`, {}, { preserveScroll: true });
};

// For an admin who lost their phone: they set two-factor sign-in up again at their next sign-in.
const resetTwoFactor = (admin: AdminRow) => {
    if (window.confirm(`Reset two-factor sign-in for ${admin.name}? They set it up again the next time they sign in.`)) {
        router.post(`/admin/team/${admin.id}/reset-two-factor`, {}, { preserveScroll: true });
    }
};

const inputClass =
    'mt-1.5 w-full rounded-xl border bg-background px-3 py-2 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';
</script>

<template>
    <Head title="Admin team" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="UserCog"
            title="Admin team"
            description="Who can sign in to this panel, and which parts of it each one may use. Roles are set under Roles & permissions."
            :count="admins.length"
        >
            <template #action>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="canManage"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-primary/90"
                        @click="addOpen = true"
                    >
                        <Plus class="size-4" /> Add an admin
                    </button>
                    <a href="/admin/roles" class="inline-flex items-center gap-1.5 rounded-lg border bg-card px-3 py-1.5 text-sm font-medium transition hover:bg-muted">
                        <KeyRound class="size-4" /> Roles & permissions
                    </a>
                </div>
            </template>
        </PageHeader>

        <!-- Add an admin: they get an email with a link to choose their own password. -->
        <Dialog :open="addOpen" @update:open="(open: boolean) => { if (!open) addOpen = false; }">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Add an admin</DialogTitle>
                    <DialogDescription>They are emailed a link to choose their password. Until they do, they cannot sign in.</DialogDescription>
                </DialogHeader>
        <form class="grid gap-4 md:grid-cols-2" @submit.prevent="addAdmin">
            <label class="text-sm font-medium">
                Name
                <input v-model="add.name" required maxlength="120" :class="inputClass" />
                <span v-if="add.errors.name" class="mt-1 block text-xs text-rose-600">{{ add.errors.name }}</span>
            </label>
            <label class="text-sm font-medium">
                Email
                <input v-model="add.email" type="email" required maxlength="190" :class="inputClass" />
                <span v-if="add.errors.email" class="mt-1 block text-xs text-rose-600">{{ add.errors.email }}</span>
            </label>
            <label class="text-sm font-medium">
                Phone <span class="font-normal text-muted-foreground">(optional)</span>
                <input v-model="add.phone" maxlength="20" :class="inputClass" />
                <span v-if="add.errors.phone" class="mt-1 block text-xs text-rose-600">{{ add.errors.phone }}</span>
            </label>
            <label class="text-sm font-medium">
                Role
                <select v-model="add.admin_role_id" required :class="inputClass">
                    <option :value="null" disabled>Choose a role</option>
                    <option v-for="role in roles" :key="role.id" :value="role.id" :disabled="!role.can_give">
                        {{ role.name }}{{ role.can_give ? '' : ' (more access than you hold)' }}
                    </option>
                </select>
                <span v-if="add.errors.admin_role_id" class="mt-1 block text-xs text-rose-600">{{ add.errors.admin_role_id }}</span>
            </label>
            <div class="flex items-end">
                <button
                    type="submit"
                    :disabled="add.processing"
                    class="w-full rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50"
                >
                    Add admin
                </button>
            </div>
        </form>
            </DialogContent>
        </Dialog>

        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full min-w-[860px] text-sm">
                <thead class="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                    <tr>
                        <th class="px-4 py-3 font-medium">Admin</th>
                        <th class="px-4 py-3 font-medium">Role</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="admin in admins" :key="admin.id" class="align-top">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-medium">{{ admin.name }}</span>
                                <span v-if="admin.is_self" class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">You</span>
                            </div>
                            <div class="text-xs text-muted-foreground">{{ admin.email }}<template v-if="admin.phone"> · {{ admin.phone }}</template></div>
                            <div class="text-xs text-muted-foreground">Added {{ admin.created_at }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <select
                                    :disabled="!admin.can_change"
                                    class="rounded-lg border bg-background px-2 py-1.5 text-sm disabled:opacity-50"
                                    :value="pending[admin.id] ?? admin.role?.id ?? ''"
                                    @change="pending[admin.id] = Number(($event.target as HTMLSelectElement).value)"
                                >
                                    <option v-if="!admin.role" value="" disabled>No role: no access</option>
                                    <option v-for="role in roles" :key="role.id" :value="role.id" :disabled="!role.can_give && role.id !== admin.role?.id">
                                        {{ role.name }}
                                    </option>
                                </select>
                                <button
                                    v-if="admin.can_change && pending[admin.id] !== undefined && pending[admin.id] !== admin.role?.id"
                                    class="rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white"
                                    @click="saveRole(admin)"
                                >
                                    Save role
                                </button>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs ring-1"
                                :class="admin.suspended ? 'bg-rose-500/10 text-rose-600 ring-rose-500/20' : 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20'"
                            >
                                {{ admin.suspended ? 'Suspended' : 'Active' }}
                            </span>
                            <span
                                class="mt-1.5 block w-fit rounded-full px-2 py-0.5 text-xs ring-1"
                                :class="admin.two_factor ? 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20' : 'bg-amber-500/10 text-amber-700 ring-amber-500/20'"
                            >
                                {{ admin.two_factor ? '2FA on' : '2FA not set up' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                <button
                                    v-if="canManage && (admin.can_change || admin.is_self)"
                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                                    @click="act(admin, 'reset-link')"
                                >
                                    Send reset link
                                </button>
                                <button
                                    v-if="admin.can_change && !admin.suspended"
                                    class="rounded-lg border border-rose-500/30 px-3 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10"
                                    @click="act(admin, 'suspend')"
                                >
                                    Suspend
                                </button>
                                <button
                                    v-if="admin.can_change && admin.suspended"
                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                                    @click="act(admin, 'unsuspend')"
                                >
                                    Reinstate
                                </button>
                                <button
                                    v-if="admin.can_change && admin.two_factor"
                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                                    @click="resetTwoFactor(admin)"
                                >
                                    Reset 2FA
                                </button>
                                <span v-if="canManage && !admin.can_change && !admin.is_self" class="text-xs text-muted-foreground">Needs a super admin</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
