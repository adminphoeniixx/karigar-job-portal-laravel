<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { KeyRound, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAdminAccess } from '@/composables/useAdminAccess';

type Level = 'none' | 'view' | 'manage';

interface RoleRow {
    id: number;
    name: string;
    description: string | null;
    is_super: boolean;
    admins: number;
    permissions: Record<string, Level>;
    can_edit: boolean;
    can_delete: boolean;
}

interface Section {
    key: string;
    label: string;
    description: string;
}

const props = defineProps<{
    roles: RoleRow[];
    sections: Section[];
    actorLevels: Record<string, Level>;
}>();

const { canManage } = useAdminAccess();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Roles & permissions', href: '/admin/roles' }] },
});

const rank: Record<Level, number> = { none: 0, view: 1, manage: 2 };
const levels: { value: Level; label: string }[] = [
    { value: 'none', label: 'None' },
    { value: 'view', label: 'View' },
    { value: 'manage', label: 'Manage' },
];

// Whether the signed-in admin holds this level, so may hand it out.
const canGive = (section: string, level: Level) => rank[props.actorLevels[section] ?? 'none'] >= rank[level];

const editing = ref<RoleRow | null>(null);
const creating = ref(false);
const open = computed(() => creating.value || editing.value !== null);

const blankPermissions = (): Record<string, Level> =>
    Object.fromEntries(props.sections.map((s) => [s.key, 'none' as Level]));

const form = useForm<{ name: string; description: string; permissions: Record<string, Level> }>({
    name: '',
    description: '',
    permissions: blankPermissions(),
});

const startNew = () => {
    editing.value = null;
    creating.value = true;
    form.reset();
    form.clearErrors();
    form.permissions = blankPermissions();
};

const startEdit = (role: RoleRow) => {
    creating.value = false;
    editing.value = role;
    form.clearErrors();
    form.name = role.name;
    form.description = role.description ?? '';
    form.permissions = Object.fromEntries(props.sections.map((s) => [s.key, role.permissions[s.key] ?? 'none']));
};

const close = () => {
    editing.value = null;
    creating.value = false;
};

const save = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => close(),
    };

    if (editing.value) {
        form.patch(`/admin/roles/${editing.value.id}`, options);
    } else {
        form.post('/admin/roles', options);
    }
};

const remove = (role: RoleRow) => {
    if (!window.confirm(`Delete the role "${role.name}"? This cannot be undone.`)) {
        return;
    }

    router.delete(`/admin/roles/${role.id}`, { preserveScroll: true });
};

const summary = (role: RoleRow) => {
    if (role.is_super) {
        return 'Everything, including admin accounts and roles.';
    }

    const granted = Object.entries(role.permissions).filter(([, level]) => level !== 'none');

    if (granted.length === 0) {
        return 'No access to any section yet.';
    }

    return granted
        .map(([key, level]) => `${props.sections.find((s) => s.key === key)?.label ?? key} (${level})`)
        .join(' · ');
};

const inputClass =
    'mt-1.5 w-full rounded-xl border bg-background px-3 py-2 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';
</script>

<template>
    <Head title="Roles & permissions" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6 lg:p-8">
        <PageHeader
            :icon="KeyRound"
            title="Roles & permissions"
            description="A role says which parts of this panel its admins may view, or view and manage. An admin only gets the sections their role gives."
            :count="roles.length"
        >
            <template #action>
                <button
                    v-if="canManage"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-primary/90"
                    @click="startNew"
                >
                    <Plus class="size-4" /> New role
                </button>
            </template>
        </PageHeader>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <div v-for="role in roles" :key="role.id" class="flex flex-col gap-3 rounded-2xl border bg-card p-5">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="font-semibold">{{ role.name }}</h2>
                            <span v-if="role.is_super" class="rounded-full bg-foreground px-2 py-0.5 text-[11px] text-background">Full access</span>
                        </div>
                        <p v-if="role.description" class="mt-0.5 text-sm text-muted-foreground">{{ role.description }}</p>
                    </div>
                    <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                        {{ role.admins }} {{ role.admins === 1 ? 'admin' : 'admins' }}
                    </span>
                </div>
                <p class="text-xs leading-relaxed text-muted-foreground">{{ summary(role) }}</p>
                <div class="mt-auto flex flex-wrap gap-2">
                    <button
                        v-if="canManage && role.can_edit"
                        class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-medium transition hover:bg-muted"
                        @click="startEdit(role)"
                    >
                        <Pencil class="size-3.5" /> Edit
                    </button>
                    <button
                        v-if="canManage && role.can_delete"
                        class="inline-flex items-center gap-1 rounded-lg border border-rose-500/30 px-3 py-1.5 text-xs font-medium text-rose-600 transition hover:bg-rose-500/10"
                        @click="remove(role)"
                    >
                        <Trash2 class="size-3.5" /> Delete
                    </button>
                </div>
            </div>
        </div>

        <Dialog :open="open" @update:open="(value: boolean) => { if (!value) close(); }">
            <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{{ editing ? `Edit “${editing.name}”` : 'New role' }}</DialogTitle>
                    <DialogDescription>
                        Set each section to None, View (open the pages, change nothing) or Manage (change things). Options you do not hold are greyed out.
                    </DialogDescription>
                </DialogHeader>
                <form class="flex flex-col gap-5" @submit.prevent="save">
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="text-sm font-medium">
                            Name
                            <input v-model="form.name" required maxlength="60" :class="inputClass" />
                            <span v-if="form.errors.name" class="mt-1 block text-xs text-rose-600">{{ form.errors.name }}</span>
                        </label>
                        <label class="text-sm font-medium">
                            Description <span class="font-normal text-muted-foreground">(optional)</span>
                            <input v-model="form.description" maxlength="255" :class="inputClass" />
                        </label>
                    </div>

                    <div class="overflow-x-auto rounded-xl border">
                        <table class="w-full text-sm">
                            <thead class="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th class="px-4 py-2.5 font-medium">Section</th>
                                    <th v-for="level in levels" :key="level.value" class="px-2 py-2.5 text-center sm:px-4 font-medium">{{ level.label }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="section in sections" :key="section.key">
                                    <td class="px-4 py-2.5">
                                        <div class="font-medium">{{ section.label }}</div>
                                        <div class="text-xs text-muted-foreground">{{ section.description }}</div>
                                    </td>
                                    <td v-for="level in levels" :key="level.value" class="px-2 py-2.5 text-center sm:px-4">
                                        <input
                                            v-model="form.permissions[section.key]"
                                            type="radio"
                                            :name="`perm-${section.key}`"
                                            :value="level.value"
                                            :disabled="!canGive(section.key, level.value) || form.processing"
                                            class="size-4 accent-primary disabled:opacity-40"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="form.errors.permissions" class="text-sm text-rose-600">{{ form.errors.permissions }}</p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border px-4 py-2 text-sm font-medium transition hover:bg-muted" @click="close">Cancel</button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-lg bg-primary px-5 py-2 text-sm font-semibold text-white transition hover:bg-primary/90 disabled:opacity-50"
                        >
                            {{ editing ? 'Save role' : 'Create role' }}
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
