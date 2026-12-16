// A job's description and note keep plain text with two marks, the same in
// the apps and on the website (tester, 16 Dec 2026): **bold**, and a line
// starting with "• " (or "- " / "* ") as a bullet point. Nothing is turned
// into HTML: the parts are rendered as text, so a job can't inject markup.

export interface TextPart {
    text: string;
    bold: boolean;
}

export type TextBlock = { type: 'paragraph'; lines: TextPart[][] } | { type: 'list'; items: TextPart[][] };

export const BULLET = '• ';

const BULLET_LINE = /^\s*(?:•|-|\*)\s+/;

export const isBulletLine = (line: string) => BULLET_LINE.test(line);

/** "Must know **silk** work" → three parts, the middle one bold. */
export const parseInline = (line: string): TextPart[] => {
    const parts: TextPart[] = [];
    const pattern = /\*\*(.+?)\*\*/g;
    let last = 0;

    for (const match of line.matchAll(pattern)) {
        const at = match.index ?? 0;

        if (at > last) {
            parts.push({ text: line.slice(last, at), bold: false });
        }

        parts.push({ text: match[1], bold: true });
        last = at + match[0].length;
    }

    if (last < line.length) {
        parts.push({ text: line.slice(last), bold: false });
    }

    return parts;
};

/** The text in paragraphs and bullet lists, each line in its parts. */
export const parseFormattedText = (text: string | null | undefined): TextBlock[] => {
    const blocks: TextBlock[] = [];

    for (const raw of (text ?? '').replace(/\r\n?/g, '\n').split('\n')) {
        const line = raw.trimEnd();
        const last = blocks[blocks.length - 1];

        if (isBulletLine(line)) {
            const item = parseInline(line.replace(BULLET_LINE, ''));

            if (last?.type === 'list') {
                last.items.push(item);
            } else {
                blocks.push({ type: 'list', items: [item] });
            }
        } else if (line.trim() === '') {
            // A blank line ends the paragraph or list.
            if (last && !(last.type === 'paragraph' && last.lines.length === 0)) {
                blocks.push({ type: 'paragraph', lines: [] });
            }
        } else if (last?.type === 'paragraph') {
            last.lines.push(parseInline(line));
        } else {
            blocks.push({ type: 'paragraph', lines: [parseInline(line)] });
        }
    }

    return blocks.filter((block) => (block.type === 'paragraph' ? block.lines.length > 0 : block.items.length > 0));
};

/** The text without its marks: for one-line excerpts. */
export const plainText = (text: string | null | undefined): string =>
    (text ?? '')
        .split('\n')
        .map((line) => line.replace(BULLET_LINE, '').replace(/\*\*(.+?)\*\*/g, '$1'))
        .join('\n');
