import { Link, router, usePage } from '@inertiajs/react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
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
import type { IconName } from '@/components/icon';
import { DialogForm, FormDialog } from '@/components/office/form';
import {
    ActionButton,
    Avatar,
    Empty,
    Modal,
    PageHeader,
} from '@/components/office/ui';
import { api } from '@/lib/api';
import { formatDate, formatDateTime, formatTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { getEcho, useOnline, useRealtime } from '@/lib/realtime';
import type { ChatEvent } from '@/lib/realtime';
import { cn } from '@/lib/utils';
import type { Attachment, Option, Person } from '@/types/office';

type Channel = {
    id: number;
    type: 'public' | 'private' | 'dm';
    project_id: number | null;
    name: string;
    joined: boolean;
    unread: number;
    user_ids: number[];
};

type Message = {
    id: number;
    channel_id: number;
    parent_id: number | null;
    body: string;
    edited_at: string | null;
    pinned_at: string | null;
    created_at: string;
    replies_count: number;
    user: Person;
    attachments: Attachment[];
    reactions: { emoji: string; user_ids: number[]; names: string[] }[];
};

type Current = {
    id: number;
    name: string;
    topic: string | null;
    type: Channel['type'];
    project_id: number | null;
    archived_at: string | null;
    members: (Person & { job_title: string | null })[];
    joined: boolean;
    can_manage: boolean;
};

type Props = {
    channels: Channel[];
    channel: Current | null;
    messages: Message[];
    users: Option[];
    projects: Option[];
    emoji: string[];
};

type Side =
    | { kind: 'thread'; root: Message }
    | { kind: 'pinned' }
    | { kind: 'members' }
    | null;

const PAGE = 40;

const upsert = (list: Message[], m: Message): Message[] =>
    list.some((x) => x.id === m.id)
        ? list.map((x) => (x.id === m.id ? m : x))
        : [...list, m].sort((a, b) => a.id - b.id);

const failed = (e: unknown) =>
    toast.error(e instanceof Error ? e.message : t('Something went wrong.'));

export default function Chat(props: Props) {
    const { channels, channel, users } = props;
    const [searching, setSearching] = useState(false);

    // Unread counts for every channel except the open one, which marks itself read.
    useRealtime(
        'chat',
        useCallback(
            (e: ChatEvent) => {
                if (e.channel_id !== channel?.id) {
                    router.reload({ only: ['channels'] });
                }
            },
            [channel?.id],
        ),
    );

    return (
        <div className="-mx-[28px] -mt-[26px] -mb-[44px] flex h-[calc(100dvh-70px)] max-md:-mx-4 max-md:-mt-5 max-md:h-[calc(100dvh-60px)]">
            <aside
                className={cn(
                    'w-full shrink-0 flex-col border-r border-(--o-border) bg-white md:flex md:w-64',
                    channel ? 'hidden' : 'flex',
                )}
            >
                <div className="flex items-center gap-2 p-4 pb-2">
                    <h2 className="flex-1 text-base font-semibold">
                        {t('Chat')}
                    </h2>
                    <button
                        type="button"
                        className="page-btn"
                        aria-label={t('Search messages')}
                        onClick={() => setSearching(true)}
                    >
                        <Icon name="MagnifyingGlass" />
                    </button>
                </div>
                <nav
                    className="flex-1 overflow-y-auto p-2"
                    aria-label={t('Conversations')}
                >
                    <ChannelGroup
                        title={t('Channels')}
                        channels={channels.filter((c) => c.type !== 'dm')}
                        current={channel?.id}
                        action={
                            <FormDialog
                                icon="Plus"
                                small
                                variant="outline"
                                triggerTitle={t('New channel')}
                                title={t('New channel')}
                                fields={[
                                    {
                                        name: 'name',
                                        label: 'Name',
                                        required: true,
                                        placeholder: 'design-team',
                                        hint: 'Lowercase letters, numbers and dashes.',
                                    },
                                    { name: 'topic', label: 'Topic' },
                                    {
                                        name: 'type',
                                        label: 'Who can see it',
                                        type: 'select',
                                        options: [
                                            {
                                                id: 'public',
                                                name: t('Everyone in the office'),
                                            },
                                            {
                                                id: 'private',
                                                name: t('Only the members'),
                                            },
                                        ],
                                    },
                                    {
                                        name: 'member_ids',
                                        label: 'Members',
                                        type: 'people',
                                        options: users,
                                    },
                                ]}
                                action="/office/chat/channels"
                                submit="Create channel"
                            />
                        }
                    />
                    <ChannelGroup
                        title={t('Direct messages')}
                        channels={channels.filter((c) => c.type === 'dm')}
                        current={channel?.id}
                        action={
                            <FormDialog
                                icon="Plus"
                                small
                                variant="outline"
                                triggerTitle={t('New message')}
                                title={t('New message')}
                                fields={[
                                    {
                                        name: 'user_ids',
                                        label: 'To',
                                        type: 'people',
                                        options: users,
                                        hint: 'Choose one person, or up to eight for a group.',
                                    },
                                ]}
                                action="/office/chat/direct"
                                submit="Start conversation"
                            />
                        }
                    />
                </nav>
            </aside>
            {channel ? (
                <Conversation {...props} channel={channel} key={channel.id} />
            ) : (
                <div className="hidden flex-1 place-items-center md:grid">
                    <PageHeader title={t('Chat')} icon="ChatsCircle" />
                    <Empty
                        icon="ChatsCircle"
                        message={t('Choose a conversation to start.')}
                    />
                </div>
            )}
            <Modal
                open={searching}
                onClose={() => setSearching(false)}
                title={t('Search messages')}
            >
                <Search onOpen={() => setSearching(false)} />
            </Modal>
        </div>
    );
}

function ChannelGroup({
    title,
    channels,
    current,
    action,
}: {
    title: string;
    channels: Channel[];
    current?: number;
    action: ReactNode;
}) {
    const online = useOnline();

    return (
        <div className="mb-4">
            <div className="flex items-center justify-between px-2 py-1.5">
                <h3 className="text-xs font-semibold text-(--o-muted)">
                    {title}
                </h3>
                {action}
            </div>
            {channels.map((c) => {
                const icon: IconName =
                    c.type === 'public' ? 'Hash' : 'LockSimple';
                const unread = c.id === current ? 0 : c.unread;

                return (
                    <Link
                        key={c.id}
                        href={`/office/chat/${c.id}`}
                        aria-current={c.id === current ? 'page' : undefined}
                        className={cn(
                            'flex items-center gap-2.5 rounded-xl px-2.5 py-2',
                            c.id === current
                                ? 'bg-(--o-primary-light) font-semibold text-(--o-primary-dark)'
                                : 'hover:bg-(--o-tint)',
                            !c.joined && 'text-(--o-muted)',
                            unread > 0 && 'font-semibold',
                        )}
                    >
                        {c.type === 'dm' ? (
                            <Avatar
                                name={c.name}
                                size={24}
                                online={c.user_ids.some((id) =>
                                    online.includes(id),
                                )}
                            />
                        ) : (
                            <Icon name={icon} size={16} />
                        )}
                        <span className="min-w-0 flex-1 truncate">
                            {c.name}
                        </span>
                        {unread > 0 && (
                            <span className="rounded-full bg-(--o-primary) px-2 py-0.5 text-[11px] font-semibold text-white">
                                {unread}
                                <span className="sr-only"> {t('unread')}</span>
                            </span>
                        )}
                    </Link>
                );
            })}
        </div>
    );
}

function Conversation({
    channel,
    messages: initial,
    users,
    projects,
    emoji,
}: Props & { channel: Current }) {
    const { user } = usePage().props.auth;
    const online = useOnline();
    const [messages, setMessages] = useState(initial);
    const [more, setMore] = useState(initial.length === PAGE);
    const [side, setSide] = useState<Side>(null);
    const [replies, setReplies] = useState<Message[]>([]);
    const [pinned, setPinned] = useState<Message[]>([]);
    const [toTask, setToTask] = useState<Message | null>(null);
    const [typing, setTyping] = useState<Record<number, string>>({});
    const scroller = useRef<HTMLDivElement>(null);
    const nearBottom = useRef(true);
    const base = `/office/chat/${channel.id}`;
    const canPost = channel.joined && !channel.archived_at;
    const threadId = side?.kind === 'thread' ? side.root.id : null;

    const markRead = useCallback(() => {
        if (channel.joined && document.visibilityState === 'visible') {
            api(`${base}/read`, 'POST').catch(() => undefined);
        }
    }, [base, channel.joined]);

    useEffect(() => {
        markRead();
        document.addEventListener('visibilitychange', markRead);

        return () =>
            document.removeEventListener('visibilitychange', markRead);
    }, [markRead]);

    const place = useCallback(
        (m: Message) => {
            if (m.parent_id === null) {
                setMessages((list) => upsert(list, m));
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
        [threadId],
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
        setSide((s) =>
            s?.kind === 'thread' && s.root.id === id ? null : s,
        );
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
                    markRead();
                }
            },
            [channel.id, markRead, refresh, remove],
        ),
    );

    useRealtime(
        'reconnected',
        useCallback(() => {
            api<Message[]>(`${base}/messages`)
                .then((latest) => {
                    setMessages(latest);
                    setMore(latest.length === PAGE);
                })
                .catch(() => undefined);
            router.reload({ only: ['channels'] });
        }, [base]),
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
            const older = await api<Message[]>(
                `${base}/messages?before=${messages[0].id}`,
            );
            setMore(older.length === PAGE);
            setMessages((list) => [...older, ...list]);
            requestAnimationFrame(() => {
                if (box) {
                    box.scrollTop += box.scrollHeight - before;
                }
            });
        } catch (e) {
            failed(e);
        }
    };

    const openThread = async (root: Message) => {
        setReplies([]);
        setSide({ kind: 'thread', root });

        try {
            setReplies(
                await api<Message[]>(`${base}/messages?parent=${root.id}`),
            );
        } catch (e) {
            failed(e);
        }
    };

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

        if (!parent) {
            nearBottom.current = true;
        }

        place(await api<Message>(`${base}/messages`, 'POST', form));

        if (parent) {
            void refresh(parent);
        }
    };

    const actions: MessageActions = {
        me: user.id,
        canPost,
        emoji,
        names: channel.members.map((m) => m.name),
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
        task: projects.length ? setToTask : undefined,
    };

    const typingNames = Object.values(typing);

    return (
        <>
            <section
                className={cn(
                    'min-w-0 flex-1 flex-col bg-white',
                    side ? 'hidden lg:flex' : 'flex',
                )}
            >
                <PageHeadline
                    channel={channel}
                    onPinned={openPinned}
                    onMembers={() => setSide({ kind: 'members' })}
                    isOnline={
                        channel.type === 'dm' &&
                        channel.members.some(
                            (m) => m.id !== user.id && online.includes(m.id),
                        )
                    }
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
                                <MessageRow
                                    message={m}
                                    actions={actions}
                                    onThread={() => void openThread(m)}
                                />
                            </div>
                        );
                    })}
                </div>
                <div className="px-4 pb-4">
                    <p
                        aria-live="polite"
                        className="h-5 px-2 text-xs text-(--o-muted)"
                    >
                        {typingNames.length > 0 &&
                            t(':names typing…', {
                                names: typingNames.join(', '),
                            })}
                    </p>
                    {canPost ? (
                        <Composer
                            members={channel.members.filter(
                                (m) => m.id !== user.id,
                            )}
                            placeholder={t('Message :name', {
                                name:
                                    channel.type === 'dm'
                                        ? channel.name
                                        : `#${channel.name}`,
                            })}
                            onSend={(b, f) => send(b, f)}
                            onTyping={whisper}
                        />
                    ) : (
                        <div className="flex items-center justify-center gap-3 rounded-2xl bg-(--o-tint) p-4">
                            {channel.archived_at
                                ? t('This channel is archived.')
                                : t('Join this channel to take part.')}
                            {!channel.archived_at && (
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
                <aside className="flex w-full shrink-0 flex-col border-l border-(--o-border) bg-white lg:w-96">
                    <div className="flex h-16 items-center justify-between border-b border-(--o-border) px-5">
                        <h2 className="text-base font-semibold">
                            {t(
                                {
                                    thread: 'Thread',
                                    pinned: 'Pinned messages',
                                    members: 'Members',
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
                        {side.kind === 'members' && (
                            <div className="px-5">
                                <ul className="space-y-3">
                                    {channel.members.map((m) => (
                                        <li
                                            key={m.id}
                                            className="flex items-center gap-3"
                                        >
                                            <Avatar
                                                name={m.name}
                                                online={online.includes(m.id)}
                                            />
                                            <span>
                                                <span className="block font-medium">
                                                    {m.name}
                                                </span>
                                                <span className="block text-xs text-(--o-muted)">
                                                    {m.job_title}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                <div className="mt-6 flex flex-wrap gap-2">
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
                                                    member_ids:
                                                        channel.members.map(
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
                                        </>
                                    )}
                                    {channel.joined &&
                                        channel.type !== 'dm' &&
                                        !channel.project_id && (
                                            <ActionButton
                                                href={`${base}/leave`}
                                                icon="SignOut"
                                                confirm={t(
                                                    'Leave this channel?',
                                                )}
                                            >
                                                {t('Leave')}
                                            </ActionButton>
                                        )}
                                </div>
                                {channel.project_id && (
                                    <p className="mt-4 text-xs text-(--o-muted)">
                                        {t(
                                            'Members follow the project. Change them on the project page.',
                                        )}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                    {side.kind === 'thread' && canPost && (
                        <div className="p-4">
                            <Composer
                                members={channel.members.filter(
                                    (m) => m.id !== user.id,
                                )}
                                placeholder={t('Reply')}
                                onSend={(b, f) => send(b, f, side.root.id)}
                                onTyping={whisper}
                            />
                        </div>
                    )}
                </aside>
            )}

            <Modal
                open={!!toTask}
                onClose={() => setToTask(null)}
                title={t('Create a task from this message')}
            >
                {toTask && (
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
                            title: toTask.body.split('\n')[0].slice(0, 255),
                            ...(channel.project_id
                                ? { project_id: channel.project_id }
                                : {}),
                        }}
                        action={`/office/chat/messages/${toTask.id}/task`}
                        submit="Create task"
                        onDone={() => setToTask(null)}
                    />
                )}
            </Modal>
        </>
    );
}

function PageHeadline({
    channel,
    onPinned,
    onMembers,
    isOnline,
}: {
    channel: Current;
    onPinned: () => void;
    onMembers: () => void;
    isOnline: boolean;
}) {
    return (
        <header className="flex h-16 shrink-0 items-center gap-3 border-b border-(--o-border) px-5">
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
                <h1 className="truncate text-base font-semibold">
                    {channel.name}
                </h1>
                {channel.topic && (
                    <p className="truncate text-xs text-(--o-muted)">
                        {channel.topic}
                    </p>
                )}
            </div>
            <button
                type="button"
                className="page-btn"
                aria-label={t('Pinned messages')}
                onClick={onPinned}
            >
                <Icon name="PushPin" size={16} />
            </button>
            <button
                type="button"
                className="page-btn inline-flex items-center gap-1.5"
                aria-label={t('Members')}
                onClick={onMembers}
            >
                <Icon name="Users" size={16} /> {channel.members.length}
            </button>
        </header>
    );
}

type MessageActions = {
    me: number;
    canPost: boolean;
    emoji: string[];
    names: string[];
    react: (m: Message, emoji: string) => void;
    pin: (m: Message) => void;
    edit: (m: Message, body: string) => Promise<unknown>;
    remove: (m: Message) => void;
    task?: (m: Message) => void;
};

function MessageRow({
    message: m,
    actions: a,
    onThread,
}: {
    message: Message;
    actions: MessageActions;
    onThread?: () => void;
}) {
    const { roles } = usePage().props.auth;
    const [editing, setEditing] = useState<string | null>(null);
    const [picker, setPicker] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const mine = m.user.id === a.me;

    return (
        <article className="group relative flex gap-3 px-5 py-2 hover:bg-(--o-bg)">
            <Avatar name={m.user.name} size={36} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <span className="font-semibold">{m.user.name}</span>
                    <time
                        dateTime={m.created_at}
                        title={formatDateTime(m.created_at)}
                        className="text-xs text-(--o-muted)"
                    >
                        {formatTime(m.created_at)}
                    </time>
                    {m.pinned_at && (
                        <Icon
                            name="PushPin"
                            label={t('Pinned')}
                            className="self-center text-(--o-primary)"
                        />
                    )}
                </p>
                {editing === null ? (
                    <p className="break-words whitespace-pre-wrap">
                        <Body text={m.body} names={a.names} />
                        {m.edited_at && (
                            <span className="text-xs text-(--o-muted)">
                                {' '}
                                ({t('edited')})
                            </span>
                        )}
                    </p>
                ) : (
                    <form
                        className="mt-1"
                        onSubmit={(e) => {
                            e.preventDefault();

                            if (editing.trim()) {
                                void a
                                    .edit(m, editing)
                                    .then(() => setEditing(null));
                            }
                        }}
                    >
                        <textarea
                            autoFocus
                            aria-label={t('Edit message')}
                            className="form-textarea"
                            rows={2}
                            value={editing}
                            onChange={(e) => setEditing(e.target.value)}
                            onKeyDown={(e) =>
                                e.key === 'Escape' && setEditing(null)
                            }
                        />
                        <div className="mt-1.5 flex gap-2">
                            <button className="btn-primary btn-xs">
                                {t('Save')}
                            </button>
                            <button
                                type="button"
                                className="btn-outline btn-xs"
                                onClick={() => setEditing(null)}
                            >
                                {t('Cancel')}
                            </button>
                        </div>
                    </form>
                )}
                {m.attachments.length > 0 && (
                    <div className="mt-2 flex flex-wrap gap-2">
                        {m.attachments.map((f) => (
                            <a
                                key={f.id}
                                href={`/office/attachments/${f.id}`}
                                target="_blank"
                                rel="noopener"
                                className="overflow-hidden rounded-xl border border-(--o-border) bg-white hover:border-(--o-primary)"
                            >
                                {/^image\/(png|jpeg|gif|webp)$/.test(
                                    f.mime ?? '',
                                ) ? (
                                    <img
                                        src={`/office/attachments/${f.id}`}
                                        alt={f.name}
                                        className="h-44 max-w-xs object-cover"
                                    />
                                ) : (
                                    <span className="flex max-w-xs items-center gap-2 px-3.5 py-2.5">
                                        <Icon
                                            name="FileText"
                                            size={20}
                                            className="text-(--o-primary)"
                                        />
                                        <span className="truncate">
                                            {f.name}
                                        </span>
                                    </span>
                                )}
                            </a>
                        ))}
                    </div>
                )}
                {(m.reactions.length > 0 || m.replies_count > 0) && (
                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                        {m.reactions.map((r) => (
                            <button
                                key={r.emoji}
                                type="button"
                                title={r.names.join(', ')}
                                disabled={!a.canPost}
                                aria-pressed={r.user_ids.includes(a.me)}
                                onClick={() => a.react(m, r.emoji)}
                                className={cn(
                                    'rounded-full border px-2 py-0.5 text-xs',
                                    r.user_ids.includes(a.me)
                                        ? 'border-(--o-primary) bg-(--o-primary-light)'
                                        : 'border-(--o-border) bg-white',
                                )}
                            >
                                {r.emoji} {r.user_ids.length}
                            </button>
                        ))}
                        {onThread && m.replies_count > 0 && (
                            <button
                                type="button"
                                onClick={onThread}
                                className="px-1 text-xs font-semibold text-(--o-primary) hover:underline"
                            >
                                {m.replies_count === 1
                                    ? t('1 reply')
                                    : t(':n replies', { n: m.replies_count })}
                            </button>
                        )}
                    </div>
                )}
            </div>

            <div
                className={cn(
                    'absolute -top-3 right-4 flex rounded-xl border border-(--o-border) bg-white shadow-sm transition group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:static pointer-coarse:self-start pointer-coarse:opacity-100',
                    picker ? 'opacity-100' : 'opacity-0',
                )}
            >
                {a.canPost && (
                    <span className="relative">
                        <Tool
                            icon="Smiley"
                            name={t('React')}
                            onClick={() => setPicker(!picker)}
                        />
                        {picker && (
                            <span className="absolute top-full right-0 z-10 mt-1 flex rounded-xl border border-(--o-border) bg-white p-1 shadow-lg max-sm:-right-24">
                                {a.emoji.map((e) => (
                                    <button
                                        key={e}
                                        type="button"
                                        className="rounded-lg p-1.5 text-base hover:bg-(--o-tint)"
                                        onClick={() => {
                                            a.react(m, e);
                                            setPicker(false);
                                        }}
                                    >
                                        {e}
                                    </button>
                                ))}
                            </span>
                        )}
                    </span>
                )}
                {onThread && (
                    <Tool
                        icon="ChatCircleText"
                        name={t('Reply in thread')}
                        onClick={onThread}
                    />
                )}
                {a.canPost && (
                    <Tool
                        icon="PushPin"
                        name={t(m.pinned_at ? 'Unpin' : 'Pin')}
                        onClick={() => a.pin(m)}
                    />
                )}
                {a.task && m.body && (
                    <Tool
                        icon="ListChecks"
                        name={t('Create task')}
                        onClick={() => a.task?.(m)}
                    />
                )}
                {mine && a.canPost && (
                    <Tool
                        icon="PencilSimple"
                        name={t('Edit')}
                        onClick={() => setEditing(m.body)}
                    />
                )}
                {(mine || roles.includes('Admin')) && (
                    <Tool
                        icon="Trash"
                        name={t('Delete')}
                        onClick={() => setDeleting(true)}
                    />
                )}
            </div>
            <Modal
                open={deleting}
                onClose={() => setDeleting(false)}
                title={t('Delete message?')}
                subtitle={t('Its files are deleted too. This cannot be undone.')}
            >
                <div className="modal-footer mt-0!">
                    <button
                        type="button"
                        className="btn-outline"
                        onClick={() => setDeleting(false)}
                    >
                        {t('Keep it')}
                    </button>
                    <button
                        type="button"
                        className="btn-danger"
                        onClick={() => {
                            a.remove(m);
                            setDeleting(false);
                        }}
                    >
                        {t('Delete')}
                    </button>
                </div>
            </Modal>
        </article>
    );
}

function Tool({
    icon,
    name,
    onClick,
}: {
    icon: IconName;
    name: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            title={name}
            aria-label={name}
            onClick={onClick}
            className="p-2 text-(--o-muted) hover:text-(--o-primary)"
        >
            <Icon name={icon} size={16} />
        </button>
    );
}

/** Turns links and @mentions into elements. Everything else stays plain text. */
function Body({ text, names }: { text: string; names: string[] }) {
    const pattern = useMemo(() => {
        const people = [...names, 'channel']
            .sort((a, b) => b.length - a.length)
            .map((n) => n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));

        return new RegExp(`(https?://[^\\s]+|@(?:${people.join('|')}))`, 'gi');
    }, [names]);

    return text.split(pattern).map((part, i) =>
        i % 2 === 0 ? (
            part
        ) : part.startsWith('@') ? (
            <span
                key={i}
                className="rounded bg-(--o-primary-light) px-1 font-medium text-(--o-primary-dark)"
            >
                {part}
            </span>
        ) : (
            <a
                key={i}
                href={part}
                target="_blank"
                rel="noopener noreferrer"
                className="text-(--o-primary) underline"
            >
                {part}
            </a>
        ),
    );
}

function Composer({
    members,
    placeholder,
    onSend,
    onTyping,
}: {
    members: Person[];
    placeholder: string;
    onSend: (body: string, files: File[]) => Promise<void>;
    onTyping: () => void;
}) {
    const [body, setBody] = useState('');
    const [files, setFiles] = useState<File[]>([]);
    const [busy, setBusy] = useState(false);
    const [query, setQuery] = useState<string | null>(null);
    const [choice, setChoice] = useState(0);
    const input = useRef<HTMLTextAreaElement>(null);
    const picker = useRef<HTMLInputElement>(null);

    const matches =
        query === null
            ? []
            : [...members, { id: 0, name: 'channel' }]
                  .filter((m) =>
                      m.name.toLowerCase().includes(query.toLowerCase()),
                  )
                  .slice(0, 6);

    const change = (value: string, caret: number) => {
        setBody(value);
        setChoice(0);
        setQuery(
            value.slice(0, caret).match(/(?:^|\s)@([^\s@]{0,30})$/)?.[1] ??
                null,
        );
        onTyping();
    };

    const mention = (name: string) => {
        const caret = input.current?.selectionStart ?? body.length;
        const start = body.slice(0, caret).replace(/@[^\s@]*$/, `@${name} `);
        setBody(start + body.slice(caret));
        setQuery(null);
        requestAnimationFrame(() => {
            input.current?.focus();
            input.current?.setSelectionRange(start.length, start.length);
        });
    };

    const submit = async (e?: FormEvent) => {
        e?.preventDefault();

        if (busy || (!body.trim() && files.length === 0)) {
            return;
        }

        setBusy(true);

        try {
            await onSend(body.trim(), files);
            setBody('');
            setFiles([]);
            setQuery(null);
        } catch (error) {
            // The text stays in the box so nothing is lost.
            failed(error);
        } finally {
            setBusy(false);
            requestAnimationFrame(() => input.current?.focus());
        }
    };

    const keys = (e: KeyboardEvent) => {
        if (e.nativeEvent.isComposing) {
            return;
        }

        if (matches.length > 0) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const step = e.key === 'ArrowDown' ? 1 : matches.length - 1;
                setChoice((choice + step) % matches.length);

                return;
            }

            if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                mention(matches[choice].name);

                return;
            }

            if (e.key === 'Escape') {
                setQuery(null);

                return;
            }
        }

        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            void submit();
        }
    };

    return (
        <form
            onSubmit={submit}
            className="relative rounded-2xl border border-(--o-input-border) bg-white focus-within:border-(--o-primary)"
        >
            {matches.length > 0 && (
                <ul className="absolute bottom-full left-2 z-10 mb-2 w-64 rounded-2xl border border-(--o-border) bg-white p-1.5 shadow-lg">
                    {matches.map((m, i) => (
                        <li key={m.id}>
                            <button
                                type="button"
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => mention(m.name)}
                                className={cn(
                                    'flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left',
                                    i === choice && 'bg-(--o-primary-light)',
                                )}
                            >
                                {m.id ? (
                                    <Avatar name={m.name} size={24} />
                                ) : (
                                    <Icon name="Megaphone" size={18} />
                                )}
                                {m.id ? m.name : t('channel (everyone here)')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {files.length > 0 && (
                <div className="flex flex-wrap gap-2 px-3 pt-3">
                    {files.map((f, i) => (
                        <span
                            key={`${f.name}-${i}`}
                            className="inline-flex max-w-56 items-center gap-2 rounded-lg bg-(--o-tint) px-2.5 py-1.5 text-xs"
                        >
                            <span className="truncate">{f.name}</span>
                            <button
                                type="button"
                                aria-label={t('Remove :item', { item: f.name })}
                                onClick={() =>
                                    setFiles(files.filter((_, n) => n !== i))
                                }
                            >
                                <Icon name="X" />
                            </button>
                        </span>
                    ))}
                </div>
            )}
            <div className="flex items-end gap-1 p-1.5">
                <input
                    ref={picker}
                    type="file"
                    multiple
                    className="hidden"
                    onChange={(e) => {
                        const added = Array.from(e.target.files ?? []);
                        const ok = added.filter(
                            (f) => f.size <= 20 * 1024 * 1024,
                        );

                        if (ok.length < added.length) {
                            toast.error(t('Files can be up to 20 MB each.'));
                        }

                        setFiles([...files, ...ok].slice(0, 10));
                        e.target.value = '';
                    }}
                />
                <button
                    type="button"
                    className="p-2.5 text-(--o-muted) hover:text-(--o-primary)"
                    aria-label={t('Attach files')}
                    onClick={() => picker.current?.click()}
                >
                    <Icon name="Paperclip" size={20} />
                </button>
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
                    className="field-sizing-content max-h-48 min-h-10 flex-1 resize-none py-2.5 outline-none"
                />
                <button
                    type="submit"
                    disabled={busy || (!body.trim() && files.length === 0)}
                    aria-label={t('Send')}
                    className="btn-primary p-2.5!"
                >
                    <Icon name="PaperPlaneTilt" size={18} />
                </button>
            </div>
        </form>
    );
}

type Hit = {
    id: number;
    channel_id: number;
    body: string;
    created_at: string;
    user: string;
    channel: string;
};

function Search({ onOpen }: { onOpen: () => void }) {
    const [query, setQuery] = useState('');
    const [hits, setHits] = useState<Hit[] | null>(null);

    useEffect(() => {
        if (query.trim().length < 2) {
            setHits(null);

            return;
        }

        let current = true;
        const id = setTimeout(() => {
            api<Hit[]>(`/office/chat/search?q=${encodeURIComponent(query)}`)
                .then((x) => current && setHits(x))
                .catch(failed);
        }, 250);

        return () => {
            current = false;
            clearTimeout(id);
        };
    }, [query]);

    return (
        <>
            <input
                autoFocus
                type="search"
                maxLength={100}
                className="form-input"
                aria-label={t('Search messages')}
                placeholder={t('Type at least two letters')}
                value={query}
                onChange={(e) => setQuery(e.target.value)}
            />
            {hits?.length === 0 && <Empty message={t('No messages found.')} />}
            <ul className="mt-3 max-h-96 overflow-y-auto">
                {hits?.map((h) => (
                    <li key={h.id}>
                        <Link
                            href={`/office/chat/${h.channel_id}`}
                            onClick={onOpen}
                            className="block rounded-xl p-3 hover:bg-(--o-tint)"
                        >
                            <span className="text-xs text-(--o-muted)">
                                {h.user} · {h.channel} ·{' '}
                                {formatDateTime(h.created_at)}
                            </span>
                            <span className="line-clamp-2 block">{h.body}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </>
    );
}
