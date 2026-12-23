import type { ReactNode } from 'react';
import { useMemo } from 'react';
import { cn } from '@/lib/utils';

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const wordy = /[\p{L}\p{N}_*~`]/u;
const marks: Record<string, string> = {
    '**': 'b',
    '*': 'b',
    _: 'i',
    '~~': 's',
    '~': 's',
};

/**
 * Turns the text of a message into elements: *bold*, _italic_, ~crossed out~, `code`, blocks
 * of code, quotes, lists, links and @mentions. It never makes HTML out of what people type.
 */
export function Body({ text, names }: { text: string; names: string[] }) {
    const shown = useMemo(() => blocks(text, names), [text, names]);
    const onlyEmoji =
        text.length < 24 &&
        /^(?:\p{Extended_Pictographic}|\p{Regional_Indicator}|[\u200d\ufe0f\s]|\p{Emoji_Modifier})+$/u.test(
            text,
        );

    return (
        <div
            className={cn(
                'space-y-1 [overflow-wrap:anywhere]',
                onlyEmoji && 'text-3xl leading-tight',
            )}
        >
            {shown}
        </div>
    );
}

function blocks(text: string, names: string[]): ReactNode[] {
    const out: ReactNode[] = [];
    const parts = text.split('```');

    // A block that was never closed is ordinary text.
    if (parts.length % 2 === 0) {
        const rest = parts.pop();
        parts[parts.length - 1] += `\`\`\`${rest}`;
    }

    const mentions = new RegExp(
        `^@(?:${[...names, 'channel', 'here']
            .sort((a, b) => b.length - a.length)
            .map(escape)
            .join('|')})(?![\\p{L}\\p{N}]|-[\\p{L}\\p{N}])`,
        'iu',
    );

    parts.forEach((part, n) => {
        if (n % 2 === 1) {
            out.push(
                <pre
                    key={`c${n}`}
                    className="overflow-x-auto rounded-xl border border-(--o-border) bg-(--o-bg) p-3 font-mono text-xs [overflow-wrap:normal]"
                >
                    {part.replace(/^\w*\n/, '').replace(/\n$/, '')}
                </pre>,
            );
        } else if (part.trim()) {
            out.push(
                ...lines(part.replace(/^\n+|\s+$/g, ''), mentions, `t${n}`),
            );
        }
    });

    return out;
}

const kinds: [string, RegExp][] = [
    ['quote', /^>\s?/],
    ['ul', /^\s*[-•]\s+/],
    ['ol', /^\s*\d{1,3}[.)]\s+/],
];

function lines(text: string, mentions: RegExp, key: string): ReactNode[] {
    const groups: { kind: string; first: string; lines: string[] }[] = [];

    for (const line of text.split('\n')) {
        const found = kinds.find(([, sign]) => sign.test(line));
        const kind = found?.[0] ?? 'p';
        const clean = found ? line.replace(found[1], '') : line;
        const last = groups.at(-1);

        if (last?.kind === kind) {
            last.lines.push(clean);
        } else {
            groups.push({ kind, first: line, lines: [clean] });
        }
    }

    return groups.map((g, i) => {
        const id = `${key}-${i}`;
        const items = g.lines.map((l, n) => (
            <li key={n}>{inline(l, mentions)}</li>
        ));

        if (g.kind === 'ul') {
            return (
                <ul key={id} className="list-disc space-y-0.5 pl-5">
                    {items}
                </ul>
            );
        }

        if (g.kind === 'ol') {
            return (
                <ol
                    key={id}
                    start={parseInt(g.first.trim(), 10)}
                    className="list-decimal space-y-0.5 pl-6"
                >
                    {items}
                </ol>
            );
        }

        const content = inline(g.lines.join('\n'), mentions);

        return g.kind === 'quote' ? (
            <blockquote
                key={id}
                className="border-l-4 border-(--o-border) pl-3 whitespace-pre-wrap text-(--o-muted)"
            >
                {content}
            </blockquote>
        ) : (
            <p key={id} className="whitespace-pre-wrap">
                {content}
            </p>
        );
    });
}

function inline(text: string, mentions: RegExp): ReactNode[] {
    const out: ReactNode[] = [];
    let plain = '';
    let at = 0;
    const add = (node: ReactNode, length: number) => {
        if (plain) {
            out.push(plain);
            plain = '';
        }

        out.push(node);
        at += length;
    };

    while (at < text.length) {
        const rest = text.slice(at);
        const free = at === 0 || !wordy.test(text[at - 1]);
        const code = rest.match(/^`([^`\n]+)`/);
        const named = rest.match(/^\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/);
        const url = free ? rest.match(/^https?:\/\/[^\s<]+/)?.[0] : undefined;
        const mention = free && rest[0] === '@' ? rest.match(mentions) : null;
        const mark = free
            ? rest.match(/^(\*\*|~~|[*_~])(?=\S)([^\n]*?\S)\1(?![\p{L}\p{N}*_~])/u)
            : null;

        if (code) {
            add(
                <code
                    key={at}
                    className="rounded-md border border-(--o-border) bg-(--o-bg) px-1.5 py-0.5 font-mono text-[0.9em]"
                >
                    {code[1]}
                </code>,
                code[0].length,
            );
        } else if (named) {
            add(<Web key={at} url={named[2]} text={named[1]} />, named[0].length);
        } else if (url) {
            // A full stop after an address belongs to the sentence.
            const clean = url.replace(/[.,;:!?)\]'"*_~]+$/, '');
            add(<Web key={at} url={clean} text={clean} />, clean.length);
        } else if (mention) {
            add(
                <span
                    key={at}
                    className="rounded bg-(--o-primary-light) px-1 font-medium text-(--o-primary-dark)"
                >
                    {mention[0]}
                </span>,
                mention[0].length,
            );
        } else if (mark) {
            const inner = inline(mark[2], mentions);
            const kind = marks[mark[1]];
            add(
                kind === 'b' ? (
                    <strong key={at}>{inner}</strong>
                ) : kind === 'i' ? (
                    <em key={at}>{inner}</em>
                ) : (
                    <s key={at}>{inner}</s>
                ),
                mark[0].length,
            );
        } else {
            plain += text[at];
            at += 1;
        }
    }

    if (plain) {
        out.push(plain);
    }

    return out;
}

function Web({ url, text }: { url: string; text: string }) {
    return (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            title={url}
            className="text-(--o-primary) underline"
        >
            {text}
        </a>
    );
}
