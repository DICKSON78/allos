import type { ClipboardEvent, FormEvent, KeyboardEvent, Ref } from 'react';
import {
    useEffect,
    useImperativeHandle,
    useMemo,
    useRef,
    useState,
} from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { EmojiPicker } from '@/components/office/chat/emoji';
import { LaterDialog } from '@/components/office/chat/later';
import { Popover } from '@/components/office/chat/popover';
import { useShared } from '@/components/office/chat/types';
import { Avatar } from '@/components/office/ui';
import { api } from '@/lib/api';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Person } from '@/types/office';

export type ComposerHandle = { add: (files: File[]) => void };

type Choice = {
    key: string;
    insert: string;
    label: string;
    hint?: string;
    icon?: IconName;
};

const commands: [string, string, string, IconName][] = [
    ['task', '/task Write the report @Name', 'Make a task', 'ListChecks'],
    ['call', '/call', 'Start a call', 'PhoneCall'],
    ['status', '/status At lunch', 'Set your status', 'Smiley'],
    ['dnd', '/dnd 30', 'No notifications for some minutes', 'Moon'],
    ['mute', '/mute', 'Mute this conversation, or hear it again', 'BellSlash'],
];

const formats: [IconName, string, string, string][] = [
    ['TextB', 'Bold', '*', '*'],
    ['TextItalic', 'Italic', '_', '_'],
    ['TextStrikethrough', 'Crossed out', '~', '~'],
    ['Code', 'Code', '`', '`'],
    ['CodeBlock', 'Block of code', '```\n', '\n```'],
    ['Quotes', 'Quote', '> ', ''],
    ['ListBullets', 'List', '- ', ''],
];

const failed = (e: unknown) =>
    toast.error(e instanceof Error ? e.message : t('Something went wrong.'));

export function Composer({
    channelId,
    parentId,
    draft = '',
    members,
    placeholder,
    onSend,
    onTyping,
    onCommand,
    ref,
}: {
    channelId: number;
    parentId?: number;
    draft?: string;
    members: Person[];
    placeholder: string;
    onSend: (body: string, files: File[]) => Promise<void>;
    onTyping: () => void;
    /** Runs "/name words". */
    onCommand: (name: string, words: string) => Promise<void> | void;
    ref?: Ref<ComposerHandle>;
}) {
    const { groups, emoji } = useShared();
    const [body, setBody] = useState(draft);
    const [files, setFiles] = useState<File[]>([]);
    const [busy, setBusy] = useState(false);
    const [query, setQuery] = useState<string | null>(null);
    const [choice, setChoice] = useState(0);
    const [picking, setPicking] = useState(false);
    const [later, setLater] = useState(false);
    const [tools, setTools] = useState(false);
    const input = useRef<HTMLTextAreaElement>(null);
    const picker = useRef<HTMLInputElement>(null);
    const [emojiButton, setEmojiButton] = useState<HTMLElement | null>(null);

    // The draft is kept on the server, so it is there on another device too.
    const unsaved = useRef<string | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const keep = useRef(() => {});
    keep.current = () => {
        clearTimeout(timer.current);

        if (unsaved.current !== null) {
            const text = unsaved.current;
            unsaved.current = null;
            api(`/office/chat/${channelId}/draft`, 'POST', {
                body: text,
                parent_id: parentId ?? 0,
            }).catch(() => undefined);
        }
    };
    const write = (text: string) => {
        setBody(text);
        unsaved.current = text;
        clearTimeout(timer.current);
        timer.current = setTimeout(() => keep.current(), 1000);
    };
    const forget = () => {
        clearTimeout(timer.current);
        unsaved.current = null;
    };
    useEffect(() => {
        const leaving = () => keep.current();
        window.addEventListener('pagehide', leaving);

        return () => {
            window.removeEventListener('pagehide', leaving);
            leaving();
        };
    }, []);

    const add = (added: File[]) => {
        const ok = added.filter((f) => f.size <= 20 * 1024 * 1024);

        if (ok.length < added.length) {
            toast.error(t('Files can be up to 20 MB each.'));
        }

        if (files.length + ok.length > 10) {
            toast.error(t('At most 10 files in one message.'));
        }

        setFiles((list) => [...list, ...ok].slice(0, 10));
        input.current?.focus();
    };
    useImperativeHandle(ref, () => ({ add }));

    const choicesNow: Choice[] = useMemo(() => {
        const typed = body.match(/^\/([a-z]*)$/);

        if (typed) {
            return commands
                .filter(([name]) => name.startsWith(typed[1]))
                .map(([name, , label, icon]) => ({
                    key: name,
                    insert: `/${name} `,
                    label: `/${name}`,
                    hint: t(label),
                    icon,
                }));
        }

        if (query === null) {
            return [];
        }

        const has = (s: string) =>
            s.toLowerCase().includes(query.toLowerCase());

        return [
            ...members
                .filter((m) => has(m.name))
                .map((m) => ({
                    key: `p${m.id}`,
                    insert: m.name,
                    label: m.name,
                })),
            ...groups
                .filter((g) => has(g.handle) || has(g.name))
                .map((g) => ({
                    key: `g${g.id}`,
                    insert: g.handle,
                    label: `@${g.handle}`,
                    hint: g.name,
                    icon: 'UsersThree' as IconName,
                })),
            ...[
                ['channel', 'Everyone here'],
                ['here', 'Everyone who is active now'],
            ]
                .filter(([name]) => has(name))
                .map(([name, hint]) => ({
                    key: name,
                    insert: name,
                    label: `@${name}`,
                    hint: t(hint),
                    icon: 'Megaphone' as IconName,
                })),
        ].slice(0, 7);
    }, [body, query, members, groups]);

    const change = (value: string, caret: number) => {
        write(value);
        setChoice(0);
        setQuery(
            value.slice(0, caret).match(/(?:^|\s)@([^\s@]{0,30})$/)?.[1] ??
                null,
        );
        onTyping();
    };

    const placeCaret = (from: number, to = from) =>
        requestAnimationFrame(() => {
            input.current?.focus();
            input.current?.setSelectionRange(from, to);
        });

    const take = (c: Choice) => {
        if (body.startsWith('/') && query === null) {
            write(c.insert);
            placeCaret(c.insert.length);

            return;
        }

        const caret = input.current?.selectionStart ?? body.length;
        const start = body
            .slice(0, caret)
            .replace(/@[^\s@]*$/, () => `@${c.insert} `);
        write(start + body.slice(caret));
        setQuery(null);
        placeCaret(start.length);
    };

    /** Puts signs around the selected words, or in front of every selected line. */
    const format = (before: string, after: string) => {
        const box = input.current;

        if (!box) {
            return;
        }

        let from = box.selectionStart;
        const to = box.selectionEnd;

        if (after) {
            write(
                body.slice(0, from) +
                    before +
                    body.slice(from, to) +
                    after +
                    body.slice(to),
            );
            placeCaret(from + before.length, to + before.length);

            return;
        }

        from = body.lastIndexOf('\n', from - 1) + 1;
        const marked = body
            .slice(from, to)
            .split('\n')
            .map((line) => before + line)
            .join('\n');
        write(body.slice(0, from) + marked + body.slice(to));
        placeCaret(from + marked.length);
    };

    const insert = (text: string) => {
        const caret = input.current?.selectionStart ?? body.length;
        write(body.slice(0, caret) + text + body.slice(caret));
        placeCaret(caret + text.length);
    };

    const run = async (work: () => Promise<void> | void) => {
        setBusy(true);

        try {
            forget();
            await work();
            setBody('');
            setFiles([]);
            setQuery(null);
        } catch (error) {
            // The text stays in the box so nothing is lost.
            unsaved.current = body;
            failed(error);
        } finally {
            setBusy(false);
            requestAnimationFrame(() => input.current?.focus());
        }
    };

    const submit = (e?: FormEvent) => {
        e?.preventDefault();

        if (busy || (!body.trim() && files.length === 0)) {
            return;
        }

        const command = body.trim().match(/^\/([a-z]+)(?:\s+([\s\S]*))?$/);

        if (command && commands.some(([name]) => name === command[1])) {
            void run(async () => {
                await onCommand(command[1], command[2]?.trim() ?? '');
                await api(`/office/chat/${channelId}/draft`, 'POST', {
                    body: '',
                    parent_id: parentId ?? 0,
                });
            });
        } else {
            void run(() => onSend(body.trim(), files));
        }
    };

    const schedule = (when: Date) => {
        setLater(false);
        void run(async () => {
            const form = new FormData();
            form.append('body', body.trim());
            form.append('send_at', when.toISOString());
            files.forEach((f) => form.append('files[]', f));

            if (parentId) {
                form.append('parent_id', String(parentId));
            }

            await api(`/office/chat/${channelId}/schedule`, 'POST', form);
            toast.success(
                t('It will be sent on :time.', {
                    time: formatDateTime(when.toISOString()),
                }),
            );
        });
    };

    const keys = (e: KeyboardEvent) => {
        if (e.nativeEvent.isComposing) {
            return;
        }

        if (choicesNow.length > 0) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const step = e.key === 'ArrowDown' ? 1 : choicesNow.length - 1;
                setChoice((choice + step) % choicesNow.length);

                return;
            }

            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                take(choicesNow[choice]);

                return;
            }

            if (e.key === 'Escape') {
                setQuery(null);

                return;
            }
        }

        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) {
            const quick = { b: '*', i: '_', e: '`' }[e.key.toLowerCase()];

            if (quick) {
                e.preventDefault();
                format(quick, quick);

                return;
            }
        }

        // Inside a block of code Enter starts a new line.
        const open =
            (body.slice(0, input.current?.selectionStart).split('```').length -
                1) %
                2 ===
            1;

        if (e.key === 'Enter' && !e.shiftKey && !open) {
            e.preventDefault();
            submit();
        }
    };

    const paste = (e: ClipboardEvent) => {
        const pasted = Array.from(e.clipboardData.files);

        if (pasted.length > 0) {
            e.preventDefault();
            const stamp = new Date()
                .toISOString()
                .slice(0, 19)
                .replace(/[T:]/g, '-');
            // Every screenshot arrives as "image.png", so it gets the time as its name.
            add(
                pasted.map((f, i) =>
                    f.name === 'image.png'
                        ? new File(
                              [f],
                              `screenshot-${stamp}${i ? `-${i}` : ''}.png`,
                              { type: f.type },
                          )
                        : f,
                ),
            );
        }
    };

    const empty = !body.trim() && files.length === 0;
    const tool =
        'rounded-lg p-1.5 text-(--o-muted) hover:bg-(--o-tint) hover:text-(--o-primary)';

    return (
        <form
            onSubmit={submit}
            className="relative rounded-2xl border border-(--o-input-border) bg-white focus-within:border-(--o-primary)"
        >
            {choicesNow.length > 0 && (
                <ul className="absolute bottom-full left-2 z-10 mb-2 w-80 max-w-[calc(100%-16px)] rounded-2xl border border-(--o-border) bg-white p-1.5 shadow-lg">
                    {choicesNow.map((c, i) => (
                        <li key={c.key}>
                            <button
                                type="button"
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => take(c)}
                                className={cn(
                                    'flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left',
                                    i === choice && 'bg-(--o-primary-light)',
                                )}
                            >
                                {c.icon ? (
                                    <Icon name={c.icon} size={18} />
                                ) : (
                                    <Avatar name={c.label} size={24} />
                                )}
                                <span className="font-medium">{c.label}</span>
                                {c.hint && (
                                    <span className="truncate text-xs text-(--o-muted)">
                                        {c.hint}
                                    </span>
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div
                className={cn(
                    'flex-wrap gap-0.5 border-b border-(--o-border) px-2 py-1 sm:flex',
                    tools ? 'flex' : 'hidden',
                )}
            >
                {formats.map(([icon, name, before, after]) => (
                    <button
                        key={name}
                        type="button"
                        title={t(name)}
                        aria-label={t(name)}
                        className={tool}
                        onMouseDown={(e) => e.preventDefault()}
                        onClick={() => format(before, after)}
                    >
                        <Icon name={icon} size={16} />
                    </button>
                ))}
            </div>
            {files.length > 0 && (
                <div className="flex flex-wrap gap-2 px-3 pt-3">
                    {files.map((f, i) => (
                        <Chosen
                            key={`${f.name}-${i}`}
                            file={f}
                            onRemove={() =>
                                setFiles(files.filter((_, n) => n !== i))
                            }
                        />
                    ))}
                </div>
            )}
            <textarea
                ref={input}
                rows={1}
                maxLength={8000}
                aria-label={placeholder}
                placeholder={placeholder}
                value={body}
                onChange={(e) =>
                    change(e.target.value, e.target.selectionStart)
                }
                onKeyDown={keys}
                onPaste={paste}
                className="field-sizing-content block max-h-48 min-h-10 w-full resize-none px-3.5 pt-2.5 pb-1 outline-none"
            />
            <div className="flex items-center gap-0.5 p-1.5 pt-0">
                <input
                    ref={picker}
                    type="file"
                    multiple
                    className="hidden"
                    onChange={(e) => {
                        add(Array.from(e.target.files ?? []));
                        e.target.value = '';
                    }}
                />
                <button
                    type="button"
                    className={tool}
                    title={t('Attach files')}
                    aria-label={t('Attach files')}
                    onClick={() => picker.current?.click()}
                >
                    <Icon name="Paperclip" size={18} />
                </button>
                <button
                    ref={setEmojiButton}
                    type="button"
                    className={tool}
                    title={t('Emoji')}
                    aria-label={t('Emoji')}
                    onClick={() => setPicking(!picking)}
                >
                    <Icon name="Smiley" size={18} />
                </button>
                <button
                    type="button"
                    className={tool}
                    title={t('Mention somebody')}
                    aria-label={t('Mention somebody')}
                    onClick={() => {
                        const caret =
                            input.current?.selectionStart ?? body.length;
                        const sign = /\S$/.test(body.slice(0, caret))
                            ? ' @'
                            : '@';
                        insert(sign);
                        setQuery('');
                    }}
                >
                    <Icon name="At" size={18} />
                </button>
                <button
                    type="button"
                    className={cn(tool, 'sm:hidden')}
                    title={t('Formatting')}
                    aria-label={t('Formatting')}
                    aria-expanded={tools}
                    onClick={() => setTools(!tools)}
                >
                    <Icon name="TextB" size={18} />
                </button>
                <span className="flex-1" />
                <button
                    type="button"
                    disabled={busy || empty}
                    className={cn(tool, 'disabled:opacity-40')}
                    title={t('Send later')}
                    aria-label={t('Send later')}
                    onClick={() => setLater(true)}
                >
                    <Icon name="ClockCountdown" size={18} />
                </button>
                <button
                    type="submit"
                    disabled={busy || empty}
                    aria-label={t('Send')}
                    className="btn-primary p-2.5!"
                >
                    <Icon name="PaperPlaneTilt" size={18} />
                </button>
            </div>
            {picking && (
                <Popover anchor={emojiButton} onClose={() => setPicking(false)}>
                    <EmojiPicker
                        quick={emoji}
                        onPick={(sign) => {
                            insert(sign);
                            setPicking(false);
                        }}
                    />
                </Popover>
            )}
            {later && (
                <LaterDialog
                    title={t('When should it be sent?')}
                    onClose={() => setLater(false)}
                    onPick={schedule}
                />
            )}
        </form>
    );
}

function Chosen({ file, onRemove }: { file: File; onRemove: () => void }) {
    const [picture, setPicture] = useState<string | null>(null);
    useEffect(() => {
        if (!file.type.startsWith('image/')) {
            return;
        }

        const url = URL.createObjectURL(file);
        setPicture(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    return (
        <span className="inline-flex max-w-56 items-center gap-2 rounded-lg bg-(--o-tint) px-2.5 py-1.5 text-xs">
            {picture && (
                <img
                    src={picture}
                    alt=""
                    className="size-9 rounded-md object-cover"
                />
            )}
            <span className="truncate">{file.name}</span>
            <button
                type="button"
                aria-label={t('Remove :item', { item: file.name })}
                onClick={onRemove}
            >
                <Icon name="X" />
            </button>
        </span>
    );
}
