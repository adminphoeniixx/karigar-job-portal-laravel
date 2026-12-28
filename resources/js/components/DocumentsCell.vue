<script setup lang="ts">
import { AlertTriangle, FileText } from '@lucide/vue';
import type { AccountDocuments } from '@/components/DocumentViewer.vue';
import { photoText, photoWrong } from '@/lib/kycPhoto';

/** The files an account has sent, one button each; the page opens the viewer. */
defineProps<{ documents: AccountDocuments }>();
defineEmits<{ open: [key: string] }>();
</script>

<template>
    <div class="flex min-w-32 flex-col items-start gap-1">
        <button
            v-for="f in documents.files"
            :key="f.key"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-xs font-medium whitespace-nowrap transition hover:border-primary hover:text-primary"
            :class="photoWrong(f.photo_check) && 'border-rose-500/40 text-rose-600 dark:text-rose-300'"
            :title="f.photo_check ? photoText[f.photo_check] : `Open ${f.label}`"
            @click="$emit('open', f.key)"
        >
            <AlertTriangle v-if="photoWrong(f.photo_check)" class="size-3.5" />
            <FileText v-else class="size-3.5" />
            {{ f.label }}
        </button>
        <span v-for="line in documents.without_file" :key="line" class="text-xs text-muted-foreground">{{ line }}</span>
        <span v-if="documents.digilocker" class="text-xs font-medium" :class="documents.digilocker.state === 'verified' ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">{{ documents.digilocker.text }}</span>
        <span v-if="!documents.files.length && !documents.without_file.length" class="text-xs text-muted-foreground">None sent</span>
    </div>
</template>
