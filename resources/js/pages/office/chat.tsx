import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useCallback, useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Conversation } from '@/components/office/chat/conversation';
import { Search } from '@/components/office/chat/search';
import { StatusMark } from '@/components/office/chat/status';
import { SharedContext } from '@/components/office/chat/types';
import type { Channel, Open, Shared } from '@/components/office/chat/types';
import { DeskView, viewList } from '@/components/office/chat/views';
import type { ViewProps } from '@/components/office/chat/views';
import { FormDialog } from '@/components/office/form';
import { Avatar, Empty, Modal } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import { useOnline, useRealtime } from '@/lib/realtime';
import type { ChatEvent } from '@/lib/realtime';
import { cn } from '@/lib/utils';

type Props = ViewProps & {
    channels: Channel[];
    threads_unread: number;
    shared: Shared;
    open?: Open;
};

export default function Chat(props: Props) {
    const { channels, shared, open, view } = props;
    const { users } = shared;
    const current = open?.channel.id;
    const [searching, setSearching] = useState(false);

    // Counts for everything except the open conversation, which marks itself read.
    useRealtime(
        'chat',
        useCallback(
            (e: ChatEvent) => {
                if (e.parent_id) {
                    router.reload({ only: ['threads_unread'] });
                } else if (e.channel_id !== current) {
                    router.reload({ only: ['channels'] });
                }
            },
            [current],
        ),
    );
    useRealtime(
        'status',
        useCallback(() => router.reload({ only: ['shared', 'auth'] }), []),
    );
    useRealtime(
        'reconnected',
        useCallback(
            () =>
                router.reload({
                    only: ['channels', 'threads_unread', 'shared'],
                }),
            [],
        ),
    );

    const title = open
        ? open.channel.name
        : t(viewList.find(([key]) => key === view)?.[1] ?? 'Chat');

    return (
        <SharedContext value={shared}>
            <Head title={title} />
            <div className="-mx-[28px] -mt-[26px] -mb-[44px] flex h-[calc(100dvh-70px)] max-md:-mx-4 max-md:-mt-5 max-md:h-[calc(100dvh-60px)]">
                <aside
                    className={cn(
                        'w-full shrink-0 flex-col border-r border-(--o-border) bg-white md:flex md:w-64',
                        open || view ? 'hidden' : 'flex',
                    )}
                >
                    <div className="flex items-center gap-2 p-4 pb-2">
                        <h2 className="flex-1 text-base font-semibold">
                            {t('Chat')}
                        </h2>
                        <button
                            type="button"
                            className="page-btn"
                            title={t('Search messages')}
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
                        <ul className="mb-4">
                            {viewList.map(([key, name, icon]) => (
                                <li key={key}>
                                    <Link
                                        href={`/office/chat/${key}`}
                                        aria-current={
                                            view === key ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex items-center gap-2.5 rounded-xl px-2.5 py-1.5',
                                            view === key
                                                ? 'bg-(--o-primary-light) font-semibold text-(--o-primary-dark)'
                                                : 'hover:bg-(--o-tint)',
                                        )}
                                    >
                                        <Icon name={icon} size={16} />
                                        <span className="flex-1">
                                            {t(name)}
                                        </span>
                                        {key === 'threads' && (
                                            <Count n={props.threads_unread} />
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        <ChannelGroup
                            title={t('Channels')}
                            channels={channels.filter((c) => c.type !== 'dm')}
                            current={current}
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
                                                    name: t(
                                                        'Everyone in the office',
                                                    ),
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
                            current={current}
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
                {open ? (
                    <Conversation
                        open={open}
                        key={`${open.channel.id}-${open.focus?.id ?? 0}`}
                    />
                ) : view ? (
                    <DeskView {...props} view={view} />
                ) : (
                    <div className="hidden flex-1 place-items-center md:grid">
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
                    <Search
                        channels={channels}
                        onOpen={() => setSearching(false)}
                    />
                </Modal>
            </div>
        </SharedContext>
    );
}

function Count({ n }: { n: number }) {
    return n > 0 ? (
        <span className="rounded-full bg-(--o-primary) px-2 py-0.5 text-[11px] font-semibold text-white">
            {n}
            <span className="sr-only"> {t('unread')}</span>
        </span>
    ) : null;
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
                const unread = c.id === current || c.muted ? 0 : c.unread;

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
                            (!c.joined || c.muted) && 'text-(--o-muted)',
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
                        {c.user_ids.length === 1 && (
                            <StatusMark userId={c.user_ids[0]} />
                        )}
                        {c.muted && (
                            <Icon
                                name="BellSlash"
                                size={14}
                                label={t('Muted')}
                            />
                        )}
                        <Count n={unread} />
                    </Link>
                );
            })}
        </div>
    );
}
