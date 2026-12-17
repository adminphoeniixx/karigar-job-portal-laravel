<script setup lang="ts">
import { Bold, List } from '@lucide/vue';
import { onMounted, ref, watch } from 'vue';
import { BULLET, isBulletLine } from '@/lib/formattedText';

// The job description and note editor (tester, 16 Dec 2026). It shows bold
// text and bullet points as they are, not as marks (17 Dec QA: the textarea
// showed **…** and "• ", so B and the list looked broken). What is saved is
// still plain text with **bold** and "• " lines, as in the apps, and the job
// page renders that text (FormattedText), never this HTML.

const model = defineModel<string>({ required: true });

const props = defineProps<{
    id?: string;
    rows?: number | string;
    maxlength?: number | string;
    placeholder?: string;
    textareaClass?: string;
}>();

const emit = defineEmits<{ focus: [] }>();

const box = ref<HTMLDivElement | null>(null);
const isBold = ref(false);
const isList = ref(false);

/** The text last read from (or written into) the box, to tell our own updates from outside ones. */
let shown = '';

const limit = () => (props.maxlength ? Number(props.maxlength) : Infinity);

const escape = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

const inline = (line: string) => escape(line).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');

/** Saved text → the editor's HTML. */
const toHtml = (text: string) => {
    let html = '';
    let list = false;

    for (const raw of (text ?? '').replace(/\r\n?/g, '\n').split('\n')) {
        if (isBulletLine(raw)) {
            if (!list) html += '<ul>';
            list = true;
            html += `<li>${inline(raw.replace(/^\s*(?:•|-|\*)\s+/, '')) || '<br>'}</li>`;
            continue;
        }

        if (list) html += '</ul>';
        list = false;
        html += `<div>${inline(raw) || '<br>'}</div>`;
    }

    return list ? `${html}</ul>` : html;
};

const boldStyle = (el: HTMLElement) => {
    const weight = el.style.fontWeight;

    return weight === 'bold' || Number(weight) >= 600;
};

/** The editor's HTML → saved text with **bold** and "• " lines. */
const toText = (root: HTMLElement) => {
    let out = '';
    const newLine = () => {
        if (out !== '' && !out.endsWith('\n')) out += '\n';
    };

    const walk = (node: Node, bold: boolean) => {
        if (node.nodeType === Node.TEXT_NODE) {
            const text = (node.textContent ?? '').replace(/\u00a0/g, ' ').replace(/\n/g, ' ');
            out += bold && text.trim() !== '' ? `**${text}**` : text;

            return;
        }

        if (!(node instanceof HTMLElement)) return;

        const tag = node.tagName;

        if (tag === 'BR') {
            out += '\n';

            return;
        }

        const nowBold = tag === 'B' || tag === 'STRONG' ? true : node.style.fontWeight ? boldStyle(node) : bold;

        if (tag === 'UL' || tag === 'OL') {
            for (const li of Array.from(node.childNodes)) {
                newLine();
                out += BULLET;
                const start = out.length;
                li instanceof HTMLElement && li.tagName === 'LI' ? li.childNodes.forEach((c) => walk(c, nowBold)) : walk(li, nowBold);
                // A bullet with only a <br> in it is an empty bullet, not two lines.
                if (out.length === start + 1 && out.endsWith('\n')) out = out.slice(0, -1);
                newLine();
            }

            return;
        }

        const block = tag === 'DIV' || tag === 'P' || tag === 'LI';

        if (block) newLine();
        const start = out.length;
        node.childNodes.forEach((c) => walk(c, nowBold));
        if (block) {
            // <div><br></div> is one empty line.
            if (out.length === start) out += '\n';
            else newLine();
        }
    };

    root.childNodes.forEach((c) => walk(c, false));

    return out
        .replace(/\n$/, '')
        .replace(/\*\*\*\*/g, '') // **a****b** → **ab**, and empty bold goes
        .split('\n')
        .map((line) => line.replace(/\s+$/, (m) => (line.trim() === '' ? '' : m)))
        .join('\n');
};

const render = (text: string) => {
    if (!box.value) return;
    box.value.innerHTML = text ? toHtml(text) : '';
    shown = text;
};

const caretToEnd = () => {
    const el = box.value;
    const selection = window.getSelection();
    if (!el || !selection) return;
    const range = document.createRange();
    range.selectNodeContents(el);
    range.collapse(false);
    selection.removeAllRanges();
    selection.addRange(range);
};

const onInput = () => {
    if (!box.value) return;
    const text = toText(box.value);

    if (text.length > limit()) {
        render(model.value ?? '');
        caretToEnd();

        return;
    }

    // An emptied box drops the browser's leftover <br>, so the hint shows again.
    if (text === '' && box.value.innerHTML !== '') box.value.innerHTML = '';
    shown = text;
    model.value = text;
    updateState();
};

const updateState = () => {
    isBold.value = document.queryCommandState?.('bold') ?? false;
    isList.value = document.queryCommandState?.('insertUnorderedList') ?? false;
};

const bold = () => {
    box.value?.focus();
    document.execCommand('bold');
    onInput();
};

const bullets = () => {
    box.value?.focus();
    document.execCommand('insertUnorderedList');
    onInput();
};

// Pasted text comes in plain, so no outside styles or links get in.
const onPaste = (event: ClipboardEvent) => {
    event.preventDefault();
    const text = event.clipboardData?.getData('text/plain') ?? '';
    document.execCommand('insertText', false, text);
};

const onKeydown = (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'b') {
        event.preventDefault();
        bold();
    }
};

onMounted(() => render(model.value ?? ''));

// Text set from outside (AI draft, a restored draft) is shown; our own typing is not re-rendered.
watch(model, (value) => {
    if ((value ?? '') !== shown) render(value ?? '');
});

const minHeight = () => `${(Number(props.rows) || 3) * 1.5 + 1}rem`;
</script>

<template>
    <div class="rounded-md border border-input shadow-sm focus-within:border-orange-500 focus-within:ring-2 focus-within:ring-orange-500/20">
        <div class="flex items-center gap-1 border-b px-1.5 py-1">
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md transition hover:bg-muted hover:text-foreground"
                :class="isBold ? 'bg-muted text-foreground' : 'text-muted-foreground'"
                :title="$t('jobForm.formatBold')"
                :aria-label="$t('jobForm.formatBold')"
                :aria-pressed="isBold"
                @mousedown.prevent
                @click="bold"
            >
                <Bold class="size-4" />
            </button>
            <button
                type="button"
                class="inline-flex size-7 items-center justify-center rounded-md transition hover:bg-muted hover:text-foreground"
                :class="isList ? 'bg-muted text-foreground' : 'text-muted-foreground'"
                :title="$t('jobForm.formatBullets')"
                :aria-label="$t('jobForm.formatBullets')"
                :aria-pressed="isList"
                @mousedown.prevent
                @click="bullets"
            >
                <List class="size-4" />
            </button>
            <span class="ml-1 hidden text-xs text-muted-foreground sm:inline">{{ $t('jobForm.formatHint') }}</span>
        </div>
        <div
            :id="id"
            ref="box"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            :aria-placeholder="placeholder"
            :data-placeholder="placeholder"
            class="rich-box block w-full resize-y overflow-auto rounded-b-md bg-transparent px-3 py-2 text-sm leading-6 focus:outline-none [&_b]:font-bold [&_strong]:font-bold [&_ul]:list-disc [&_ul]:pl-5"
            :class="textareaClass"
            :style="{ minHeight: minHeight() }"
            @input="onInput"
            @focus="emit('focus')"
            @paste="onPaste"
            @keydown="onKeydown"
            @keyup="updateState"
            @mouseup="updateState"
        />
    </div>
</template>

<style scoped>
.rich-box:empty::before {
    content: attr(data-placeholder);
    color: var(--muted-foreground, #8a8580);
    pointer-events: none;
}
</style>
