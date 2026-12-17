<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

// Delete account, as the apps do it (QA 17 Dec 2026): show what goes with
// it, then type DELETE. No password: an OTP account has none.
const props = defineProps<{
    summary: { can_delete: boolean; blocked_message: string | null; warnings: string[] } | null;
}>();

const open = ref(false);
const form = useForm({ confirm: '' });

const submit = () => {
    form.delete('/settings/profile', {
        preserveScroll: true,
        onError: () => form.reset('confirm'),
    });
};
const cancel = () => {
    form.reset();
    form.clearErrors();
};
</script>

<template>
    <div v-if="props.summary" class="space-y-6">
        <Heading variant="small" title="Delete account" description="Delete your account and everything in it" />
        <div class="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
            <div class="relative space-y-0.5 text-red-600 dark:text-red-100">
                <p class="font-medium">Warning</p>
                <p class="text-sm">Please proceed with caution, this cannot be undone.</p>
            </div>
            <p v-if="!props.summary.can_delete" class="text-sm text-red-700 dark:text-red-200">{{ props.summary.blocked_message }}</p>
            <Dialog v-else v-model:open="open">
                <DialogTrigger as-child>
                    <Button variant="destructive" data-test="delete-user-button">Delete account</Button>
                </DialogTrigger>
                <DialogContent>
                    <form class="space-y-5" @submit.prevent="submit">
                        <DialogHeader class="space-y-3">
                            <DialogTitle>Are you sure you want to delete your account?</DialogTitle>
                            <DialogDescription as="div">
                                <ul class="list-disc space-y-1 pl-5 text-left">
                                    <li v-for="(w, i) in props.summary.warnings" :key="i">{{ w }}</li>
                                </ul>
                            </DialogDescription>
                        </DialogHeader>
                        <div class="grid gap-2">
                            <Label for="confirm-delete">Type <strong>DELETE</strong> to confirm</Label>
                            <Input id="confirm-delete" v-model="form.confirm" autocomplete="off" placeholder="DELETE" />
                            <InputError :message="form.errors.confirm ?? (form.errors as Record<string, string>).password" />
                        </div>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="secondary" @click="cancel">Cancel</Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="form.processing || form.confirm.trim().toUpperCase() !== 'DELETE'"
                                data-test="confirm-delete-user-button"
                            >
                                Delete account
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
