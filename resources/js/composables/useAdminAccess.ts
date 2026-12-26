import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type AdminAccess = { super: boolean; sections: Record<string, 'view' | 'manage'>; can_manage: boolean } | null;

// What the signed-in admin may do. `canManage` is about the open page: a role with "view"
// sees the page without the buttons that change something. The server checks every change again.
export function useAdminAccess() {
    const page = usePage();
    const access = computed(() => (page.props.adminAccess ?? null) as AdminAccess);

    return {
        canManage: computed(() => access.value?.can_manage === true),
        canOpen: (section: string) => access.value?.super === true || section in (access.value?.sections ?? {}),
        canChange: (section: string) => access.value?.super === true || access.value?.sections[section] === 'manage',
    };
}
