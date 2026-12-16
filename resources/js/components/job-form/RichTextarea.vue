<script setup lang="ts">
import { Bold, List } from '@lucide/vue';
import { nextTick, ref } from 'vue';
import { BULLET, isBulletLine } from '@/lib/formattedText';

// A textarea with Bold and Bullet buttons for a job's description and note
// (tester, 16 Dec 2026). The text keeps **bold** and "• " lines; the job
// page shows them as bold and a list (FormattedText).

const model = defineModel<string>({ required: true });

const props = defineProps<{
    id?: string;
    rows?: number | string;
    maxlength?: number | string;
    placeholder?: string;
    textareaClass?: string;
}>();

const emit = defineEmits<{ focus: [] }>();

const area = ref<HTMLTextAreaElement | null>(null);

const limit = () => (props.maxlength ? Number(props.maxlength) : Infinity);

// Puts the new text in and keeps the selection where the person expects it.
const apply = (text: string, start: number, end: number) => {
    if (text.length > limit()) {
        return;
    }

    model.value = text;
    nextTick(() => {
        area.value?.focus();
        area.value?.setSelectionRange(start, end);
    });
};

const bold = () => {
    const el = area.value;

    if (!el) {
        return;
    }

    const text = model.value ?? '';
    const start = el.selectionStart;
    const end = el.selectionEnd;
    const picked = text.slice(start, end);

    // Already bold: take the marks off again.
    if (text.slice(start - 2, start) === '**' && text.slice(end, end + 2) === '**') {
        apply(text.slice(0, start - 2) + picked + text.slice(end + 2), start - 2, end - 2);

        return;
    }

    if (picked.length > 4 && picked.startsWith('**') && picked.endsWith('**')) {
        const inner = picked.slice(2, -2);
        apply(text.slice(0, start) + inner + text.slice(end), start, start + inner.length);

        return;
    }

    // Nothing picked: marks with the cursor between them, ready to type.
    const word = picked.trim() === '' ? '' : picked;
    apply(`${text.slice(0, start)}**${word}**${text.slice(end)}`, start + 2, start + 2 + word.length);
};

const bullets = () => {
    const el = area.value;

    if (!el) {
        return;
    }

    const text = model.value ?? '';
    // Every line the selection touches.
    const from = text.lastIndexOf('\n', el.selectionStart - 1) + 1;
    const nextBreak = text.indexOf('\n', el.selectionEnd);
    const to = nextBreak === -1 ? text.length : nextBreak;
    const lines = text.slice(from, to).split('\n');
    const written = lines.filter((line) => line.trim() !== '');

    // An empty line gets a bullet to type after.
    if (written.length === 0) {
        apply(`${text.slice(0, from)}${BULLET}${text.slice(to)}`, from + BULLET.length, from + BULLET.length);

        return;
    }

    // Every written line a bullet already: the button takes them off again.
    const allBullets = written.every((line) => isBulletLine(line));

    const changed = lines
        .map((line) => {
            if (allBullets) {
                return line.replace(/^\s*(?:•|-|\*)\s+/, '');
            }

            return line.trim() === '' || isBulletLine(line) ? line : `${BULLET}${line.trimStart()}`;
        })
        .join('\n');

    apply(text.slice(0, from) + changed + text.slice(to), from + changed.length, from + changed.length);
};

// Enter on a bullet line starts the next bullet; on an empty one it ends the list.
const onEnter = (event: KeyboardEvent) => {
    const el = area.value;

    if (!el || event.shiftKey || el.selectionStart !== el.selectionEnd) {
        return;
    }

    const text = model.value ?? '';
    const at = el.selectionStart;
    const lineStart = text.lastIndexOf('\n', at - 1) + 1;
    const line = text.slice(lineStart, at);

    if (!isBulletLine(line) && line.trim() !== '•') {
        return;
    }

    event.preventDefault();

    if (line.replace(/^\s*(?:•|-|\*)\s*/, '').trim() === '') {
        apply(text.slice(0, lineStart) + text.slice(at), lineStart, lineStart);

        return;
    }

    apply(`${text.slice(0, at)}\n${BULLET}${text.slice(at)}`, at + 1 + BULLET.length, at + 1 + BULLET.length);
};
</script>

<template>
    <div class="rounded-md border border-input shadow-sm focus-within:border-orange-500 focus-within:ring-2 focus-within:ring-orange-500/20">
        <div class="flex items-center gap-1 border-b px-1.5 py-1">
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-foreground"
                :title="$t('jobForm.formatBold')"
                :aria-label="$t('jobForm.formatBold')"
                @mousedown.prevent
                @click="bold"
            >
                <Bold class="size-4" />
            </button>
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-foreground"
                :title="$t('jobForm.formatBullets')"
                :aria-label="$t('jobForm.formatBullets')"
                @mousedown.prevent
                @click="bullets"
            >
                <List class="size-4" />
            </button>
            <span class="ml-1 hidden text-xs text-muted-foreground sm:inline">{{ $t('jobForm.formatHint') }}</span>
        </div>
        <textarea
            :id="id"
            ref="area"
            v-model="model"
            :rows="rows"
            :maxlength="maxlength"
            :placeholder="placeholder"
            class="block w-full resize-y rounded-b-md bg-transparent px-3 py-2 text-sm focus:outline-none"
            :class="textareaClass"
            @focus="emit('focus')"
            @keydown.enter="onEnter"
        />
    </div>
</template>
