import { Link, router, usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { Composer } from '@/components/office/chat/composer';
import type { ComposerHandle } from '@/components/office/chat/composer';
import { LaterDialog } from '@/components/office/chat/later';
import { MessageRow } from '@/components/office/chat/message';
import type { MessageActions } from '@/components/office/chat/message';
import { StatusMark, statusText } from '@/components/office/chat/status';
import { useShared } from '@/components/office/chat/types';
import type { Current, Message, Open } from '@/components/office/chat/types';
import { DialogForm, FormDialog } from '@/components/office/form';
import { ActionButton, Avatar, Empty, Modal } from '@/components/office/ui';
import { api } from '@/lib/api';
import { startCall, useCall } from '@/lib/call';
import { formatDate, formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { getEcho, useOnline, useRealtime } from '@/lib/realtime';
import type { ChatEvent } from '@/lib/realtime';
import { cn } from '@/lib/utils';
import type { Person } from '@/types/office';

type Side =
    | { kind: 'thread'; root: Message }
    | { kind: 'pinned' }
    | { kind: 'details' }
    | null;

const PAGE = 40;

const upsert = (list: Message[], m: Message): Message[] =>
    list.some((x) => x.id === m.id)
        ? list.map((x) => (x.id === m.id ? m : x))
        : [...list, m].sort((a, b) => a.id - b.id);

export const failed = (e: unknown) =>
    toast.error(e instanceof Error ? e.message : t('Something went wrong.'));

/** One conversation: messages, threads, members and the box to write in. */
export function Conversation({
    open: { channel, messages: initial, older, newer: hasNewer, focus, drafts },
    embedded,
}: {
    open: Open;
    /** Shown inside a project, without the list of conversations around it. */
    embedded?: boolean;
}) {
    const { user } = usePage().props.auth;
    const { users, projects, groups, statuses } = useShared();
    const online = useOnline();
    const [messages, setMessages] = useState(initial);
    const [more, setMore] = useState(older);
    const [newer, setNewer] = useState(hasNewer);
    const [side, setSide] = useState<Side>(null);
    const [replies, setReplies] = useState<Message[]>([]);
    const [pinned, setPinned] = useState<Message[]>([]);
    const [toTask, setToTask] = useState<{
        title: string;
        message?: Message;
    } | null>(null);
    const [reminding, setReminding] = useState<Message | null>(null);
    const [typing, setTyping] = useState<Record<number, string>>({});
    const [dropping, setDropping] = useState(false);
    // Where the reader had stopped when the conversation opened.
    const [readUpTo] = useState(channel.last_read_id);
    const scroller = useRef<HTMLDivElement>(null);
    const nearBottom = useRef(!focus);
    const mainBox = useRef<ComposerHandle>(null);
    const threadBox = useRef<ComposerHandle>(null);
    const base = `/office/chat/${channel.id}`;
    const canPost = channel.joined && !channel.archived_at;
    const threadId = side?.kind === 'thread' ? side.root.id : null;
    const names = useMemo(
        () => [
            ...channel.members.map((m) => m.name),
            ...groups.map((g) => g.handle),
        ],
        [channel.members, groups],
    );

    const markRead = useCallback(() => {
        if (channel.joined && document.visibilityState === 'visible') {
            api(`${base}/read`, 'POST').catch(() => undefined);
        }
    }, [base, channel.joined]);

    const markThread = useCallback((root: number) => {
        if (document.visibilityState === 'visible') {
            api(`/office/chat/messages/${root}/read`, 'POST')
                .then(() => router.reload({ only: ['threads_unread'] }))
                .catch(() => undefined);
        }
    }, []);

    useEffect(() => {
        markRead();
        document.addEventListener('visibilitychange', markRead);

        return () =>
            document.removeEventListener('visibilitychange', markRead);
    }, [markRead]);

    const place = useCallback(
        (m: Message) => {
            if (m.parent_id === null) {
                setMessages((list) =>
                    // Further down there are messages that are not loaded yet.
                    newer && !list.some((x) => x.id === m.id)
                        ? list
                        : upsert(list, m),
                );
                setSide((s) =>
                    s?.kind === 'thread' && s.root.id === m.id
                        ? { kind: 'thread', root: m }
                        : s,
                );
            } else if (m.parent_id === threadId) {
                setReplies((list) => upsert(list, m));
            }

            setPinned((list) =>
                m.pinned_at
                    ? upsert(list, m)
                    : list.filter((x) => x.id !== m.id),
            );
        },
        [threadId, newer],
    );

    const refresh = useCallback(
        (id: number) =>
            api<Message>(`/office/chat/messages/${id}`)
                .then(place)
                .catch(() => undefined),
        [place],
    );

    const remove = useCallback((id: number) => {
        const without = (list: Message[]) => list.filter((x) => x.id !== id);
        setMessages(without);
        setReplies(without);
        setPinned(without);
        setSide((s) => (s?.kind === 'thread' && s.root.id === id ? null : s));
    }, []);

    useRealtime(
        'chat',
        useCallback(
            (e: ChatEvent) => {
                if (e.channel_id !== channel.id) {
                    return;
                }

                if (e.action === 'deleted') {
                    remove(e.message_id);
                } else {
                    void refresh(e.message_id);
                }

                // Keeps the reply count of the parent right.
                if (e.parent_id && e.action !== 'updated') {
                    void refresh(e.parent_id);
                }

                if (e.action === 'created') {
                    setTyping(({ [e.user_id]: _done, ...rest }) => rest);

                    if (e.parent_id === null) {
                        markRead();
                    } else if (e.parent_id === threadId) {
                        markThread(e.parent_id);
                    }
                }
            },
            [channel.id, markRead, markThread, refresh, remove, threadId],
        ),
    );

    useRealtime(
        'reconnected',
        useCallback(() => {
            if (!newer) {
                api<Message[]>(`${base}/messages`)
                    .then((latest) => {
                        setMessages(latest);
                        setMore(latest.length === PAGE);
                    })
                    .catch(() => undefined);
            }
        }, [base, newer]),
    );

    useEffect(() => {
        if (!channel.joined) {
            return;
        }

        const timers = new Map<number, ReturnType<typeof setTimeout>>();
        const name = `channel.${channel.id}`;
        getEcho()
            .private(name)
            .listenForWhisper('typing', (who: Person) => {
                setTyping((x) => ({ ...x, [who.id]: who.name }));
                clearTimeout(timers.get(who.id));
                timers.set(
                    who.id,
                    setTimeout(
                        () =>
                            setTyping(({ [who.id]: _gone, ...rest }) => rest),
                        3500,
                    ),
                );
            });

        return () => {
            timers.forEach(clearTimeout);
            getEcho().leave(name);
        };
    }, [channel.id, channel.joined]);

    const lastWhisper = useRef(0);
    const whisper = () => {
        if (Date.now() - lastWhisper.current > 2000) {
            lastWhisper.current = Date.now();
            getEcho()
                .private(`channel.${channel.id}`)
                .whisper('typing', { id: user.id, name: user.name });
        }
    };

    const lastId = messages.at(-1)?.id;
    useLayoutEffect(() => {
        if (nearBottom.current && scroller.current) {
            scroller.current.scrollTop = scroller.current.scrollHeight;
        }
    }, [lastId]);

    const loadOlder = async () => {
        const box = scroller.current;
        const before = box?.scrollHeight ?? 0;

        try {
            const found = await api<Message[]>(
                `${base}/messages?before=${messages[0].id}`,
            );
            setMore(found.length === PAGE);
            setMessages((list) => [...found, ...list]);
            requestAnimationFrame(() => {
                if (box) {
                    box.scrollTop += box.scrollHeight - before;
                }
            });
        } catch (e) {
            failed(e);
        }
    };

    const loadNewer = async () => {
        try {
            const found = await api<Message[]>(
                `${base}/messages?after=${lastId}`,
            );
            setNewer(found.length === PAGE);
            setMessages((list) => [...list, ...found]);
        } catch (e) {
            failed(e);
        }
    };

    const openThread = useCallback(
        async (root: Message) => {
            setReplies([]);
            setSide({ kind: 'thread', root });

            try {
                setReplies(
                    await api<Message[]>(`${base}/messages?parent=${root.id}`),
                );
                markThread(root.id);
            } catch (e) {
                failed(e);
            }
        },
        [base, markThread],
    );

    // Goes to the message of the link that was followed, once.
    const arrived = useRef(false);
    useEffect(() => {
        if (!focus || arrived.current) {
            return;
        }

        arrived.current = true;
        const go = (id: number) =>
            document
                .getElementById(`message-${id}`)
                ?.scrollIntoView({ block: 'center' });
        go(focus.root_id);
        const root = initial.find((m) => m.id === focus.root_id);

        if (focus.thread && root) {
            void openThread(root).then(() =>
                requestAnimationFrame(() => go(focus.id)),
            );
        }
    }, [focus, initial, openThread]);

    const openPinned = async () => {
        setSide({ kind: 'pinned' });

        try {
            setPinned(await api<Message[]>(`${base}/messages?pinned=1`));
        } catch (e) {
            failed(e);
        }
    };

    const send = async (body: string, files: File[], parent?: number) => {
        const form = new FormData();
        form.append('body', body);
        files.forEach((f) => form.append('files[]', f));

        if (parent) {
            form.append('parent_id', String(parent));
        }

        sent(await api<Message>(`${base}/messages`, 'POST', form), parent);
    };

    const sent = (m: Message, parent?: number) => {
        if (newer && !parent) {
            // The new message is at the end, which is not on the screen.
            router.visit(base);

            return;
        }

        if (!parent) {
            nearBottom.current = true;
        }

        place(m);

        if (parent) {
            void refresh(parent);
        }
    };

    const put = (url: string, data: Record<string, string | number | null>) =>
        router.put(url, data, { preserveScroll: true, preserveState: true });

    const command =
        (parent?: number) => async (name: string, words: string) => {
            if (name === 'task') {
                if (!words || !channel.project_id) {
                    setToTask({ title: words });

                    return;
                }

                sent(
                    await api<Message>(`${base}/task`, 'POST', {
                        title: words,
                        parent_id: parent ?? null,
                    }),
                    parent,
                );
            } else if (name === 'call') {
                await startCall(channel.id);
            } else if (name === 'status') {
                const sign = words.match(
                    /^(\p{Extended_Pictographic}\ufe0f?|\p{Regional_Indicator}{2})\s*/u,
                );
                put('/office/chat/status', {
                    status_emoji: words ? (sign?.[1] ?? '💬') : null,
                    status_text: words.slice(sign?.[0].length ?? 0) || null,
                });
            } else if (name === 'dnd') {
                put('/office/chat/quiet', {
                    minutes: words === 'off' ? 0 : parseInt(words, 10) || 60,
                });
            } else if (name === 'mute') {
                put(`${base}/settings`, {
                    notify: channel.notify,
                    muted: channel.muted ? 0 : 1,
                });
            }
        };

    const actions: MessageActions = {
        me: user.id,
        canPost,
        names,
        react: (m, e) =>
            api<Message>(`/office/chat/messages/${m.id}/react`, 'POST', {
                emoji: e,
            })
                .then(place)
                .catch(failed),
        pin: (m) =>
            api<Message>(`/office/chat/messages/${m.id}/pin`, 'POST')
                .then(place)
                .catch(failed),
        save: (m) =>
            api(
                `/office/chat/messages/${m.id}/save`,
                m.saved ? 'DELETE' : 'POST',
            )
                .then(() => {
                    place({ ...m, saved: !m.saved });
                    toast.success(
                        t(m.saved ? 'Removed from saved.' : 'Saved for later.'),
                    );
                })
                .catch(failed),
        remind: setReminding,
        unread: (m) =>
            api(`/office/chat/messages/${m.id}/unread`, 'POST')
                .then(() =>
                    router.visit(
                        m.parent_id
                            ? '/office/chat/threads'
                            : '/office/chat?list=1',
                    ),
                )
                .catch(failed),
        copy: (m) =>
            navigator.clipboard
                .writeText(`${window.location.origin}${base}?message=${m.id}`)
                .then(() => toast.success(t('Link copied.')))
                .catch(failed),
        edit: (m, body) =>
            api<Message>(`/office/chat/messages/${m.id}`, 'PATCH', { body })
                .then(place)
                .catch(failed),
        remove: (m) =>
            api(`/office/chat/messages/${m.id}`, 'DELETE')
                .then(() => {
                    remove(m.id);

                    if (m.parent_id) {
                        void refresh(m.parent_id);
                    }
                })
                .catch(failed),
        task: projects.length
            ? (m) =>
                  setToTask({
                      title: m.body.split('\n')[0].slice(0, 255),
                      message: m,
                  })
            : undefined,
    };

    const typingNames = Object.values(typing);
    const others = channel.members.filter((m) => m.id !== user.id);
    const other =
        channel.type === 'dm' && others.length === 1 ? others[0] : null;
    const firstNew =
        readUpTo === null
            ? undefined
            : messages.find(
                  (m) =>
                      m.id > readUpTo && (m.user.id !== user.id || m.bot_name),
              )?.id;

    return (
        <>
            <section
                className={cn(
                    'relative min-w-0 flex-1 flex-col bg-white',
                    side ? 'hidden lg:flex' : 'flex',
                )}
                onDragEnter={(e) => {
                    if (canPost && e.dataTransfer.types.includes('Files')) {
                        setDropping(true);
                    }
                }}
            >
                {dropping && (
                    <div
                        className="absolute inset-3 z-20 grid place-items-center rounded-3xl border-2 border-dashed border-(--o-primary) bg-white/90 text-base font-semibold text-(--o-primary-dark)"
                        onDragOver={(e) => e.preventDefault()}
                        onDragLeave={() => setDropping(false)}
                        onDrop={(e) => {
                            e.preventDefault();
                            setDropping(false);
                            mainBox.current?.add(
                                Array.from(e.dataTransfer.files),
                            );
                        }}
                    >
                        {t('Drop the files here')}
                    </div>
                )}
                <Headline
                    channel={channel}
                    other={other}
                    embedded={embedded}
                    canPost={canPost}
                    onPinned={openPinned}
                    onDetails={() => setSide({ kind: 'details' })}
                    isOnline={others.some((m) => online.includes(m.id))}
                />
                <div
                    ref={scroller}
                    onScroll={(e) => {
                        const b = e.currentTarget;
                        nearBottom.current =
                            b.scrollHeight - b.scrollTop - b.clientHeight < 120;
                    }}
                    className="flex-1 overflow-y-auto py-4"
                >
                    {more && (
                        <div className="mb-3 text-center">
                            <button
                                type="button"
                                className="btn-outline btn-xs"
                                onClick={loadOlder}
                            >
                                {t('Show older messages')}
                            </button>
                        </div>
                    )}
                    {messages.length === 0 && (
                        <Empty
                            icon="ChatsCircle"
                            message={t('No messages yet. Say hello.')}
                        />
                    )}
                    {messages.map((m, i) => {
                        const day = formatDate(m.created_at);
                        const newDay =
                            i === 0 ||
                            formatDate(messages[i - 1].created_at) !== day;

                        return (
                            <div key={m.id}>
                                {newDay && (
                                    <p className="my-3 flex items-center gap-3 px-5 text-xs text-(--o-muted) before:h-px before:flex-1 before:bg-(--o-border) after:h-px after:flex-1 after:bg-(--o-border)">
                                        {day}
                                    </p>
                                )}
                                {m.id === firstNew && (
                                    <p className="my-2 flex items-center gap-3 px-5 text-xs font-semibold text-(--o-primary) before:h-px before:flex-1 before:bg-(--o-primary)">
                                        {t('New messages')}
                                    </p>
                                )}
                                <MessageRow
                                    message={m}
                                    actions={actions}
                                    onThread={() => void openThread(m)}
                                    marked={focus?.id === m.id}
                                />
                            </div>
                        );
                    })}
                    {newer && (
                        <div className="mt-3 flex flex-wrap justify-center gap-2 px-5">
                            <button
                                type="button"
                                className="btn-outline btn-xs"
                                onClick={loadNewer}
                            >
                                {t('Show newer messages')}
                            </button>
                            <Link href={base} className="btn-primary btn-xs">
                                {t('Go to the latest')}
                            </Link>
                        </div>
                    )}
                </div>
                <div className="px-4 pb-4">
                    <p
                        aria-live="polite"
                        className="h-5 truncate px-2 text-xs text-(--o-muted)"
                    >
                        {typingNames.length > 0
                            ? t(':names typing…', {
                                  names: typingNames.join(', '),
                              })
                            : other &&
                              statuses[other.id]?.quiet &&
                              t(':name has notifications turned off.', {
                                  name: other.name,
                              })}
                    </p>
                    {canPost ? (
                        <Composer
                            ref={mainBox}
                            channelId={channel.id}
                            draft={drafts[0]}
                            members={others}
                            placeholder={t('Message :name', {
                                name:
                                    channel.type === 'dm'
                                        ? channel.name
                                        : `#${channel.name}`,
                            })}
                            onSend={(b, f) => send(b, f)}
                            onTyping={whisper}
                            onCommand={command()}
                        />
                    ) : (
                        <div className="flex items-center justify-center gap-3 rounded-2xl bg-(--o-tint) p-4">
                            {channel.archived_at
                                ? t('This channel is archived.')
                                : t('Join this channel to take part.')}
                            {!channel.archived_at &&
                                channel.type === 'public' && (
                                    <ActionButton
                                        href={`${base}/join`}
                                        variant="primary"
                                    >
                                        {t('Join')}
                                    </ActionButton>
                                )}
                        </div>
                    )}
                </div>
            </section>

            {side && (
                <aside
                    className="flex w-full shrink-0 flex-col border-l border-(--o-border) bg-white lg:w-96"
                    onDragOver={(e) => {
                        if (side.kind === 'thread') {
                            e.preventDefault();
                        }
                    }}
                    onDrop={(e) => {
                        if (e.dataTransfer.files.length > 0) {
                            e.preventDefault();
                            threadBox.current?.add(
                                Array.from(e.dataTransfer.files),
                            );
                        }
                    }}
                >
                    <div className="flex h-16 shrink-0 items-center justify-between border-b border-(--o-border) px-5">
                        <h2 className="text-base font-semibold">
                            {t(
                                {
                                    thread: 'Thread',
                                    pinned: 'Pinned messages',
                                    details: 'Details',
                                }[side.kind],
                            )}
                        </h2>
                        <button
                            type="button"
                            className="page-btn"
                            aria-label={t('Close')}
                            onClick={() => setSide(null)}
                        >
                            <Icon name="X" />
                        </button>
                    </div>
                    <div className="flex-1 overflow-y-auto py-3">
                        {side.kind === 'thread' && (
                            <>
                                <MessageRow
                                    message={side.root}
                                    actions={actions}
                                />
                                <hr className="mx-5 my-2 border-(--o-border)" />
                                {replies.map((m) => (
                                    <MessageRow
                                        key={m.id}
                                        message={m}
                                        actions={actions}
                                        marked={focus?.id === m.id}
                                    />
                                ))}
                            </>
                        )}
                        {side.kind === 'pinned' &&
                            (pinned.length === 0 ? (
                                <Empty
                                    icon="PushPin"
                                    message={t('Nothing is pinned here.')}
                                />
                            ) : (
                                pinned.map((m) => (
                                    <MessageRow
                                        key={m.id}
                                        message={m}
                                        actions={actions}
                                    />
                                ))
                            ))}
                        {side.kind === 'details' && (
                            <Details
                                channel={channel}
                                users={users}
                                online={online}
                                embedded={embedded}
                            />
                        )}
                    </div>
                    {side.kind === 'thread' && canPost && (
                        <div className="p-4">
                            <Composer
                                key={side.root.id}
                                ref={threadBox}
                                channelId={channel.id}
                                parentId={side.root.id}
                                draft={drafts[side.root.id]}
                                members={others}
                                placeholder={t('Reply')}
                                onSend={(b, f) => send(b, f, side.root.id)}
                                onTyping={whisper}
                                onCommand={command(side.root.id)}
                            />
                        </div>
                    )}
                </aside>
            )}

            {reminding && (
                <LaterDialog
                    title={t('When should we remind you?')}
                    onClose={() => setReminding(null)}
                    onPick={(when) => {
                        api<Message>(
                            `/office/chat/messages/${reminding.id}/save`,
                            'POST',
                            { remind_at: when.toISOString() },
                        )
                            .then((m) => {
                                place(m);
                                toast.success(
                                    t('We will remind you on :time.', {
                                        time: formatDateTime(
                                            when.toISOString(),
                                        ),
                                    }),
                                );
                            })
                            .catch(failed);
                        setReminding(null);
                    }}
                />
            )}
            <Modal
                open={!!toTask}
                onClose={() => setToTask(null)}
                title={t(
                    toTask?.message
                        ? 'Create a task from this message'
                        : 'New task',
                )}
            >
                {toTask?.message ? (
                    <DialogForm
                        fields={[
                            {
                                name: 'project_id',
                                label: 'Project',
                                type: 'select',
                                options: projects,
                            },
                            { name: 'title', label: 'Title', required: true },
                        ]}
                        initial={{
                            title: toTask.title,
                            ...(channel.project_id
                                ? { project_id: channel.project_id }
                                : {}),
                        }}
                        action={`/office/chat/messages/${toTask.message.id}/task`}
                        submit="Create task"
                        onDone={() => setToTask(null)}
                    />
                ) : (
                    toTask && (
                        <TaskForm
                            title={toTask.title}
                            project={channel.project_id}
                            onSave={async (data) => {
                                sent(
                                    await api<Message>(
                                        `${base}/task`,
                                        'POST',
                                        data,
                                    ),
                                );
                                setToTask(null);
                            }}
                        />
                    )
                )}
            </Modal>
        </>
    );
}

/** For "/task" where the project is not known yet. */
function TaskForm({
    title: start,
    project,
    onSave,
}: {
    title: string;
    project: number | null;
    onSave: (data: Record<string, string>) => Promise<void>;
}) {
    const { projects } = useShared();
    const [title, setTitle] = useState(start);
    const [projectId, setProjectId] = useState(
        String(project ?? projects[0]?.id ?? ''),
    );
    const [due, setDue] = useState('');
    const [busy, setBusy] = useState(false);

    if (projects.length === 0) {
        return <p>{t('You are not in any project yet.')}</p>;
    }

    return (
        <form
            className="space-y-4"
            onSubmit={(e) => {
                e.preventDefault();
                setBusy(true);
                onSave({ title, project_id: projectId, due_on: due })
                    .catch(failed)
                    .finally(() => setBusy(false));
            }}
        >
            <label className="block">
                <span className="form-label block">{t('Task')}</span>
                <input
                    className="form-input"
                    required
                    maxLength={255}
                    value={title}
                    onChange={(e) => setTitle(e.target.value)}
                />
                <span className="form-hint block">
                    {t('Write @Full Name to give it to somebody.')}
                </span>
            </label>
            <label className="block">
                <span className="form-label block">{t('Project')}</span>
                <select
                    className="form-select"
                    value={projectId}
                    onChange={(e) => setProjectId(e.target.value)}
                >
                    {projects.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name}
                        </option>
                    ))}
                </select>
            </label>
            <label className="block">
                <span className="form-label block">{t('Due date')}</span>
                <input
                    type="date"
                    className="form-input"
                    value={due}
                    onChange={(e) => setDue(e.target.value)}
                />
            </label>
            <div className="modal-footer">
                <button className="btn-primary" disabled={busy}>
                    {t('Create task')}
                </button>
            </div>
        </form>
    );
}

function Headline({
    channel,
    other,
    embedded,
    canPost,
    onPinned,
    onDetails,
    isOnline,
}: {
    channel: Current;
    other: Person | null;
    embedded?: boolean;
    canPost: boolean;
    onPinned: () => void;
    onDetails: () => void;
    isOnline: boolean;
}) {
    const { statuses } = useShared();
    const inCall = useCall() !== null;
    const status = other ? statuses[other.id] : undefined;
    const line = status ? statusText(status) : channel.topic;

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-(--o-border) px-5">
            {!embedded && (
                <Link
                    href="/office/chat"
                    onClick={(e) => {
                        // On a phone the list replaces the conversation instead of redirecting back to it.
                        e.preventDefault();
                        router.visit('/office/chat?list=1');
                    }}
                    className="page-btn md:hidden"
                    aria-label={t('All conversations')}
                >
                    <Icon name="ArrowLeft" />
                </Link>
            )}
            {channel.type === 'dm' ? (
                <Avatar name={channel.name} online={isOnline} />
            ) : (
                <Icon
                    name={channel.type === 'public' ? 'Hash' : 'LockSimple'}
                    size={20}
                    className="text-(--o-primary)"
                />
            )}
            <div className="min-w-0 flex-1">
                <h1 className="flex items-center gap-2 text-base font-semibold">
                    <span className="truncate">{channel.name}</span>
                    {other && <StatusMark userId={other.id} />}
                    {channel.muted && (
                        <Icon
                            name="BellSlash"
                            size={16}
                            label={t('Muted')}
                            className="text-(--o-muted)"
                        />
                    )}
                </h1>
                {line && (
                    <p
                        className="truncate text-xs text-(--o-muted)"
                        title={line}
                    >
                        {line}
                    </p>
                )}
            </div>
            {canPost && !inCall && (
                <button
                    type="button"
                    className="page-btn"
                    title={t('Start a call')}
                    aria-label={t('Start a call')}
                    onClick={() => void startCall(channel.id)}
                >
                    <Icon name="PhoneCall" size={16} />
                </button>
            )}
            <button
                type="button"
                className="page-btn max-sm:hidden"
                title={t('Pinned messages')}
                aria-label={t('Pinned messages')}
                onClick={onPinned}
            >
                <Icon name="PushPin" size={16} />
            </button>
            <button
                type="button"
                className="page-btn inline-flex items-center gap-1.5"
                title={t('Members and settings')}
                aria-label={t('Members and settings')}
                onClick={onDetails}
            >
                <Icon name="Users" size={16} /> {channel.members.length}
            </button>
        </header>
    );
}

function Details({
    channel,
    users,
    online,
    embedded,
}: {
    channel: Current;
    users: { id: number | string; name: string }[];
    online: number[];
    embedded?: boolean;
}) {
    const base = `/office/chat/${channel.id}`;

    return (
        <div className="space-y-6 px-5">
            {channel.joined && !embedded && (
                <form
                    key={`${channel.notify}-${channel.muted}`}
                    className="space-y-3"
                >
                    <h3 className="font-semibold">{t('Notifications')}</h3>
                    <select
                        className="form-select"
                        aria-label={t('Notify me about')}
                        defaultValue={channel.notify ?? 'mentions'}
                        onChange={(e) =>
                            router.put(
                                `${base}/settings`,
                                {
                                    notify: e.target.value,
                                    muted: channel.muted,
                                },
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                    >
                        <option value="all">{t('Every message')}</option>
                        <option value="mentions">
                            {t('Mentions and my threads')}
                        </option>
                        <option value="nothing">{t('Nothing')}</option>
                    </select>
                    <label className="flex items-start gap-2.5">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4 accent-(--o-primary)"
                            defaultChecked={channel.muted}
                            onChange={(e) =>
                                router.put(
                                    `${base}/settings`,
                                    {
                                        notify: channel.notify,
                                        muted: e.target.checked,
                                    },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                        />
                        <span>
                            {t('Mute')}
                            <span className="block text-xs text-(--o-muted)">
                                {t(
                                    'Hides the number of new messages. You still hear about mentions.',
                                )}
                            </span>
                        </span>
                    </label>
                </form>
            )}
            <div>
                <h3 className="mb-3 font-semibold">{t('Members')}</h3>
                <ul className="space-y-3">
                    {channel.members.map((m) => (
                        <li key={m.id} className="flex items-center gap-3">
                            <Avatar
                                name={m.name}
                                online={online.includes(m.id)}
                            />
                            <span className="min-w-0">
                                <span className="flex items-center gap-2 font-medium">
                                    {m.name} <StatusMark userId={m.id} />
                                </span>
                                <span className="block text-xs text-(--o-muted)">
                                    {m.job_title}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
            {!embedded && channel.type !== 'dm' && (
                <div className="flex flex-wrap gap-2">
                    {channel.can_configure && (
                        <FormDialog
                            trigger={t('Rename')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            title={t('Name and topic')}
                            fields={[
                                {
                                    name: 'name',
                                    label: 'Name',
                                    required: true,
                                    hint: 'Lowercase letters, numbers and dashes.',
                                },
                                { name: 'topic', label: 'Topic' },
                            ]}
                            initial={{
                                name: channel.name,
                                topic: channel.topic,
                            }}
                            action={base}
                            method="put"
                        />
                    )}
                    {channel.can_manage && (
                        <>
                            <FormDialog
                                trigger={t('Edit members')}
                                icon="UserPlus"
                                small
                                variant="outline"
                                title={t('Edit members')}
                                fields={[
                                    {
                                        name: 'member_ids',
                                        label: 'Members',
                                        type: 'people',
                                        options: users,
                                    },
                                ]}
                                initial={{
                                    member_ids: channel.members.map(
                                        (m) => m.id,
                                    ),
                                }}
                                action={`${base}/members`}
                                method="put"
                            />
                            <ActionButton
                                href={`${base}/archive`}
                                icon="Archive"
                            >
                                {t(
                                    channel.archived_at
                                        ? 'Restore channel'
                                        : 'Archive channel',
                                )}
                            </ActionButton>
                            {channel.archived_at && (
                                <ActionButton
                                    href={base}
                                    method="delete"
                                    icon="Trash"
                                    confirm={t(
                                        'This deletes the channel with all its messages and files. It cannot be undone.',
                                    )}
                                >
                                    {t('Delete channel')}
                                </ActionButton>
                            )}
                        </>
                    )}
                    {channel.joined && !channel.project_id && (
                        <ActionButton
                            href={`${base}/leave`}
                            icon="SignOut"
                            confirm={t('Leave this channel?')}
                        >
                            {t('Leave')}
                        </ActionButton>
                    )}
                </div>
            )}
            {channel.project_id && (
                <p className="text-xs text-(--o-muted)">
                    {t(
                        'Members follow the project. Change them on the project page.',
                    )}
                </p>
            )}
        </div>
    );
}
