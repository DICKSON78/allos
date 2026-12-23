import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { localInput } from '@/components/office/chat/later';
import {
    Author,
    Face,
    MessageContent,
} from '@/components/office/chat/message';
import { useShared } from '@/components/office/chat/types';
import type { Channel, Message } from '@/components/office/chat/types';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, Empty, Tabs } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Person } from '@/types/office';

type Place = { id: number; name: string; type: Channel['type'] };
type Item = Message & { channel: Place };

export type ViewProps = {
    view?: ViewName;
    threads?: {
        root: Message;
        last: Message | null;
        unread: number;
        channel: Place;
    }[];
    items?: (Item & { remind_at?: string | null; done_at?: string | null })[];
    done?: boolean;
    drafts?: {
        id: number;
        channel_id: number;
        parent_id: number;
        body: string;
        updated_at: string;
        channel: Place;
    }[];
    scheduled?: {
        id: number;
        body: string;
        send_at: string;
        problem: string | null;
        files: string[];
        channel: Place;
    }[];
    all?: unknown[];
    places?: { id: number; name: string }[];
    can_manage?: boolean;
};

export type ViewName =
    | 'threads'
    | 'mentions'
    | 'saved'
    | 'drafts'
    | 'browse'
    | 'groups'
    | 'apps';

export const viewList: [ViewName, string, IconName, string][] = [
    [
        'threads',
        'Threads',
        'ChatCircleText',
        'Conversations under a message that you started, wrote in or were named in.',
    ],
    ['mentions', 'Mentions', 'At', 'Messages that name you or your group.'],
    [
        'saved',
        'Saved',
        'BookmarkSimple',
        'Messages you keep for later, and your reminders.',
    ],
    [
        'drafts',
        'Drafts and planned',
        'PencilSimple',
        'What you have not finished, and what is sent later.',
    ],
    [
        'browse',
        'All channels',
        'Compass',
        'Channels you can join, and the archive.',
    ],
    [
        'groups',
        'Groups',
        'UsersThree',
        'Mention several people at once, for example @developers.',
    ],
    [
        'apps',
        'Connected apps',
        'Plugs',
        'Other programs that write in a channel.',
    ],
];

const placeName = (c: Place) => (c.type === 'dm' ? c.name : `#${c.name}`);
const linkTo = (m: Message) =>
    `/office/chat/${m.channel_id}?message=${m.id}`;

export function DeskView({ view, ...props }: ViewProps & { view: ViewName }) {
    const [, title, icon, about] = viewList.find(([key]) => key === view)!;
    const actions: Partial<Record<ViewName, ReactNode>> = {
        groups: props.can_manage && <GroupForm />,
        apps: (props.places?.length ?? 0) > 0 && (
            <AppForm places={props.places ?? []} />
        ),
    };

    return (
        <section className="flex min-w-0 flex-1 flex-col bg-white">
            <header className="flex min-h-16 shrink-0 items-center gap-3 border-b border-(--o-border) px-5 py-2">
                <button
                    type="button"
                    className="page-btn md:hidden"
                    aria-label={t('All conversations')}
                    onClick={() => router.visit('/office/chat?list=1')}
                >
                    <Icon name="ArrowLeft" />
                </button>
                <Icon name={icon} size={20} className="text-(--o-primary)" />
                <div className="min-w-0 flex-1">
                    <h1 className="text-base font-semibold">{t(title)}</h1>
                    <p className="text-xs text-(--o-muted)">{t(about)}</p>
                </div>
                {actions[view]}
            </header>
            <div className="flex-1 overflow-y-auto p-5">
                <div className="mx-auto max-w-3xl space-y-3">
                    {view === 'threads' && <Threads {...props} />}
                    {view === 'mentions' && <Mentions {...props} />}
                    {view === 'saved' && <Saved {...props} />}
                    {view === 'drafts' && <Drafts {...props} />}
                    {view === 'browse' && <Browse {...props} />}
                    {view === 'groups' && <Groups {...props} />}
                    {view === 'apps' && <Apps {...props} />}
                </div>
            </div>
        </section>
    );
}

function Card({ children }: { children: ReactNode }) {
    return (
        <article className="rounded-2xl border border-(--o-border) bg-white p-4">
            {children}
        </article>
    );
}

function Quote({ message: m }: { message: Message }) {
    const { users, groups } = useShared();

    return (
        <div className="flex gap-3">
            <Face message={m} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <Author message={m} />
                    <time
                        dateTime={m.created_at}
                        className="text-xs text-(--o-muted)"
                    >
                        {formatDateTime(m.created_at)}
                    </time>
                </p>
                <MessageContent
                    message={m}
                    names={[
                        ...users.map((u) => u.name),
                        ...groups.map((g) => g.handle),
                    ]}
                />
            </div>
        </div>
    );
}

function Threads({ threads = [] }: Partial<ViewProps>) {
    return threads.length === 0 ? (
        <Empty
            icon="ChatCircleText"
            message={t('No threads yet. Reply to a message to start one.')}
        />
    ) : (
        threads.map(({ root, last, unread, channel }) => (
            <Card key={root.id}>
                <p className="mb-2 flex items-center gap-2 text-xs text-(--o-muted)">
                    {placeName(channel)}
                    {unread > 0 && (
                        <span className="rounded-full bg-(--o-primary) px-2 py-0.5 text-[11px] font-semibold text-white">
                            {t(':n new', { n: unread })}
                        </span>
                    )}
                </p>
                <Quote message={root} />
                {last && (
                    <div className="mt-3 ml-4 border-l-2 border-(--o-border) pl-4">
                        {root.replies_count > 1 && (
                            <p className="mb-2 text-xs text-(--o-muted)">
                                {t(':n more replies', {
                                    n: root.replies_count - 1,
                                })}
                            </p>
                        )}
                        <Quote message={last} />
                    </div>
                )}
                <Link
                    href={linkTo(last ?? root)}
                    className={`mt-3 ${unread ? 'btn-primary' : 'btn-outline'} btn-xs`}
                >
                    <Icon name="ChatCircleText" size={14} /> {t('Open thread')}
                </Link>
            </Card>
        ))
    );
}

function Mentions({ items = [] }: Partial<ViewProps>) {
    return items.length === 0 ? (
        <Empty icon="At" message={t('Nobody has mentioned you yet.')} />
    ) : (
        items.map((m) => (
            <Card key={m.id}>
                <p className="mb-2 text-xs text-(--o-muted)">
                    {placeName(m.channel)}
                </p>
                <Quote message={m} />
                <Link href={linkTo(m)} className="mt-3 btn-outline btn-xs">
                    {t('Open')}
                </Link>
            </Card>
        ))
    );
}

function Saved({ items = [], done }: Partial<ViewProps>) {
    return (
        <>
            <Tabs
                name={t('Saved')}
                active={done ? 'done' : 'open'}
                items={[
                    { key: 'open', label: 'To do' },
                    { key: 'done', label: 'Done' },
                ]}
                onChange={(key) =>
                    router.visit(
                        `/office/chat/saved${key === 'done' ? '?done=1' : ''}`,
                    )
                }
            />
            {items.length === 0 && (
                <Empty
                    icon="BookmarkSimple"
                    message={t(
                        done
                            ? 'Nothing here yet.'
                            : 'Nothing saved. Use the bookmark on a message to keep it here.',
                    )}
                />
            )}
            {items.map((m) => (
                <Card key={m.id}>
                    <p className="mb-2 flex flex-wrap items-center gap-2 text-xs text-(--o-muted)">
                        {placeName(m.channel)}
                        {m.remind_at && (
                            <span className="inline-flex items-center gap-1 font-semibold text-(--o-primary)">
                                <Icon name="ClockCountdown" />
                                {t('Reminder on :time', {
                                    time: formatDateTime(m.remind_at),
                                })}
                            </span>
                        )}
                    </p>
                    <Quote message={m} />
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Link href={linkTo(m)} className="btn-outline btn-xs">
                            {t('Open')}
                        </Link>
                        <ActionButton
                            href={`/office/chat/messages/${m.id}/done`}
                            icon={done ? 'ArrowUUpLeft' : 'CheckCircle'}
                        >
                            {t(done ? 'Back to do' : 'Done')}
                        </ActionButton>
                    </div>
                </Card>
            ))}
        </>
    );
}

function Drafts({ drafts = [], scheduled = [] }: Partial<ViewProps>) {
    return (
        <>
            <h2 className="font-semibold">{t('Planned messages')}</h2>
            {scheduled.length === 0 && (
                <p className="text-(--o-muted)">
                    {t(
                        'Nothing planned. Use the clock next to the send button.',
                    )}
                </p>
            )}
            {scheduled.map((s) => (
                <Card key={s.id}>
                    <p className="mb-1 flex flex-wrap gap-x-2 text-xs text-(--o-muted)">
                        {placeName(s.channel)}
                        <span className="font-semibold text-(--o-primary)">
                            {formatDateTime(s.send_at)}
                        </span>
                    </p>
                    <p className="[overflow-wrap:anywhere] whitespace-pre-wrap">
                        {s.body}
                    </p>
                    {s.files.length > 0 && (
                        <p className="flex items-center gap-1.5 text-xs text-(--o-muted)">
                            <Icon name="Paperclip" /> {s.files.join(', ')}
                        </p>
                    )}
                    {s.problem && (
                        <p role="alert" className="text-xs text-(--o-danger)">
                            {s.problem}
                        </p>
                    )}
                    <div className="mt-3 flex flex-wrap gap-2">
                        <FormDialog
                            trigger={t('Edit')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            title={t('Planned message')}
                            fields={[
                                {
                                    name: 'body',
                                    label: 'Message',
                                    type: 'textarea',
                                },
                                {
                                    name: 'send_at',
                                    label: 'Send at',
                                    type: 'datetime-local',
                                    required: true,
                                },
                            ]}
                            initial={{
                                body: s.body,
                                send_at: localInput(new Date(s.send_at)),
                            }}
                            action={`/office/chat/scheduled/${s.id}`}
                            method="put"
                        />
                        <ActionButton
                            href={`/office/chat/scheduled/${s.id}/send`}
                            icon="PaperPlaneTilt"
                        >
                            {t('Send now')}
                        </ActionButton>
                        <ActionButton
                            href={`/office/chat/scheduled/${s.id}`}
                            method="delete"
                            icon="Trash"
                            confirm={t(
                                'This message will be deleted and not sent.',
                            )}
                        >
                            {t('Delete')}
                        </ActionButton>
                    </div>
                </Card>
            ))}
            <h2 className="pt-4 font-semibold">{t('Drafts')}</h2>
            {drafts.length === 0 && (
                <p className="text-(--o-muted)">
                    {t('No drafts. Text you do not send is kept here.')}
                </p>
            )}
            {drafts.map((d) => (
                <Card key={d.id}>
                    <p className="mb-1 text-xs text-(--o-muted)">
                        {placeName(d.channel)}
                        {d.parent_id > 0 && ` · ${t('Thread')}`} ·{' '}
                        {formatDateTime(d.updated_at)}
                    </p>
                    <p className="line-clamp-3 [overflow-wrap:anywhere] whitespace-pre-wrap">
                        {d.body}
                    </p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Link
                            href={`/office/chat/${d.channel_id}${d.parent_id ? `?message=${d.parent_id}&thread=1` : ''}`}
                            className="btn-outline btn-xs"
                        >
                            {t('Continue')}
                        </Link>
                        <ActionButton
                            href={`/office/chat/drafts/${d.id}`}
                            method="delete"
                            icon="Trash"
                            confirm={t('Delete this draft?')}
                        >
                            {t('Delete')}
                        </ActionButton>
                    </div>
                </Card>
            ))}
        </>
    );
}

type Listed = {
    id: number;
    name: string;
    topic: string | null;
    type: Channel['type'];
    project_id: number | null;
    archived_at: string | null;
    members_count: number;
    messages_count: number;
    joined: boolean;
    can_manage: boolean;
};

function Browse({ all = [] }: Partial<ViewProps>) {
    const [tab, setTab] = useState<'open' | 'archived'>('open');
    const [query, setQuery] = useState('');
    const shown = (all as Listed[]).filter(
        (c) =>
            !!c.archived_at === (tab === 'archived') &&
            `${c.name} ${c.topic ?? ''}`
                .toLowerCase()
                .includes(query.toLowerCase()),
    );

    return (
        <>
            <div className="flex flex-wrap items-center gap-3">
                <Tabs
                    name={t('Channels')}
                    active={tab}
                    items={[
                        { key: 'open', label: 'Open' },
                        { key: 'archived', label: 'Archived', icon: 'Archive' },
                    ]}
                    onChange={setTab}
                />
                <input
                    type="search"
                    className="form-input min-w-48 flex-1"
                    placeholder={t('Search')}
                    aria-label={t('Search')}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            {shown.length === 0 && (
                <Empty icon="Hash" message={t('No channels here.')} />
            )}
            {shown.map((c) => (
                <Card key={c.id}>
                    <div className="flex flex-wrap items-center gap-3">
                        <Icon
                            name={c.type === 'public' ? 'Hash' : 'LockSimple'}
                            size={20}
                            className="text-(--o-primary)"
                        />
                        <div className="min-w-40 flex-1">
                            <Link
                                href={`/office/chat/${c.id}`}
                                className="font-semibold hover:underline"
                            >
                                {c.name}
                            </Link>
                            <p className="text-xs text-(--o-muted)">
                                {c.topic && `${c.topic} · `}
                                {t(
                                    c.members_count === 1
                                        ? '1 member'
                                        : ':n members',
                                    { n: c.members_count },
                                )}
                                {' · '}
                                {t(
                                    c.messages_count === 1
                                        ? '1 message'
                                        : ':n messages',
                                    { n: c.messages_count },
                                )}
                            </p>
                        </div>
                        {!c.archived_at && !c.joined && c.type === 'public' && (
                            <ActionButton
                                href={`/office/chat/${c.id}/join`}
                                variant="primary"
                            >
                                {t('Join')}
                            </ActionButton>
                        )}
                        {c.archived_at && c.can_manage && (
                            <>
                                <ActionButton
                                    href={`/office/chat/${c.id}/archive`}
                                    icon="ArrowUUpLeft"
                                >
                                    {t('Restore')}
                                </ActionButton>
                                <ActionButton
                                    href={`/office/chat/${c.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete channel')}
                                    confirm={t(
                                        'This deletes the channel with all its messages and files. It cannot be undone.',
                                    )}
                                />
                            </>
                        )}
                    </div>
                </Card>
            ))}
        </>
    );
}

type GroupRow = {
    id: number;
    handle: string;
    name: string;
    members: Person[];
};

function GroupForm({ group }: { group?: GroupRow }) {
    const { users } = useShared();
    const fields: FieldDef[] = [
        {
            name: 'handle',
            label: 'Written as',
            required: true,
            placeholder: 'developers',
            hint: 'Lowercase letters, numbers and dashes. People type @ in front of it.',
        },
        { name: 'name', label: 'Name', required: true },
        {
            name: 'member_ids',
            label: 'Members',
            type: 'people',
            options: users,
        },
    ];

    return (
        <FormDialog
            trigger={t(group ? 'Edit' : 'New group')}
            icon={group ? 'PencilSimple' : 'Plus'}
            small
            variant={group ? 'outline' : 'primary'}
            title={t(group ? 'Edit group' : 'New group')}
            fields={fields}
            initial={
                group && {
                    handle: group.handle,
                    name: group.name,
                    member_ids: group.members.map((m) => m.id),
                }
            }
            action={`/office/chat/groups${group ? `/${group.id}` : ''}`}
            method={group ? 'put' : 'post'}
        />
    );
}

function Groups({ all = [], can_manage }: Partial<ViewProps>) {
    return all.length === 0 ? (
        <Empty icon="UsersThree" message={t('No groups yet.')} />
    ) : (
        (all as GroupRow[]).map((g) => (
            <Card key={g.id}>
                <div className="flex flex-wrap items-start gap-3">
                    <div className="min-w-40 flex-1">
                        <p className="font-semibold">
                            {g.name}{' '}
                            <span className="rounded bg-(--o-primary-light) px-1 font-medium text-(--o-primary-dark)">
                                @{g.handle}
                            </span>
                        </p>
                        <p className="text-xs text-(--o-muted)">
                            {g.members.map((m) => m.name).join(', ')}
                        </p>
                    </div>
                    {can_manage && (
                        <div className="flex gap-2">
                            <GroupForm group={g} />
                            <ActionButton
                                href={`/office/chat/groups/${g.id}`}
                                method="delete"
                                icon="Trash"
                                title={t('Delete group')}
                                confirm={t(
                                    'Delete this group? Its members stay as they are.',
                                )}
                            />
                        </div>
                    )}
                </div>
            </Card>
        ))
    );
}

type AppRow = {
    id: number;
    name: string;
    channel_id: number;
    channel: string;
    url: string;
    last_used_at: string | null;
    user: Person;
};

function AppForm({
    app,
    places,
}: {
    app?: AppRow;
    places: { id: number; name: string }[];
}) {
    return (
        <FormDialog
            trigger={t(app ? 'Edit' : 'Connect an app')}
            icon={app ? 'PencilSimple' : 'Plus'}
            small
            variant={app ? 'outline' : 'primary'}
            title={t(app ? 'Edit app' : 'Connect an app')}
            fields={[
                {
                    name: 'name',
                    label: 'Name',
                    required: true,
                    placeholder: 'GitHub',
                    hint: 'Shown as the writer of its messages.',
                },
                {
                    name: 'channel_id',
                    label: 'Writes in',
                    type: 'select',
                    options: places,
                },
            ]}
            initial={app && { name: app.name, channel_id: app.channel_id }}
            action={`/office/chat/apps${app ? `/${app.id}` : ''}`}
            method={app ? 'put' : 'post'}
        />
    );
}

function Apps({ all = [], places = [] }: Partial<ViewProps>) {
    const { company } = usePage().props;

    return (
        <>
            <div className="rounded-2xl bg-(--o-tint) p-4 text-sm">
                <p>
                    {t(
                        'Every connected app gets its own secret address. Paste it in the other program where it asks for a webhook.',
                    )}
                </p>
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>
                        {t(
                            'GitHub: Settings, Webhooks, with content type application/json. New commits, pull requests, issues and releases appear in the channel.',
                        )}
                    </li>
                    <li>
                        {t(
                            'Other tools: anything that can send a JSON message with a "text", as they do for Slack.',
                        )}
                    </li>
                </ul>
            </div>
            {places.length === 0 && (
                <Empty
                    icon="Plugs"
                    message={t(
                        'Only the person who runs a channel or a project can connect an app to it.',
                    )}
                />
            )}
            {places.length > 0 && all.length === 0 && (
                <Empty
                    icon="Plugs"
                    message={t('No apps are connected to :name yet.', {
                        name: company.name,
                    })}
                />
            )}
            {(all as AppRow[]).map((a) => (
                <Card key={a.id}>
                    <div className="flex flex-wrap items-start gap-3">
                        <div className="min-w-40 flex-1">
                            <p className="font-semibold">{a.name}</p>
                            <p className="text-xs text-(--o-muted)">
                                #{a.channel} ·{' '}
                                {t('connected by :name', { name: a.user.name })}{' '}
                                ·{' '}
                                {a.last_used_at
                                    ? t('last used :time', {
                                          time: formatDateTime(a.last_used_at),
                                      })
                                    : t('never used')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <AppForm app={a} places={places} />
                            <ActionButton
                                href={`/office/chat/apps/${a.id}/renew`}
                                icon="ArrowClockwise"
                                confirm={t(
                                    'The app gets a new address and the old one stops working at once.',
                                )}
                            >
                                {t('New address')}
                            </ActionButton>
                            <ActionButton
                                href={`/office/chat/apps/${a.id}`}
                                method="delete"
                                icon="Trash"
                                title={t('Disconnect')}
                                confirm={t(
                                    'This app can no longer write in the channel. Its old messages stay.',
                                )}
                            />
                        </div>
                    </div>
                    <div className="mt-3 flex gap-2">
                        <input
                            readOnly
                            className="form-input font-mono text-xs"
                            aria-label={t('Secret address')}
                            value={a.url}
                            onFocus={(e) => e.target.select()}
                        />
                        <button
                            type="button"
                            className="btn-outline"
                            onClick={() =>
                                navigator.clipboard
                                    .writeText(a.url)
                                    .then(() => toast.success(t('Copied.')))
                                    .catch(() =>
                                        toast.error(
                                            t('Select the text and copy it.'),
                                        ),
                                    )
                            }
                        >
                            <Icon name="Copy" size={16} /> {t('Copy')}
                        </button>
                    </div>
                </Card>
            ))}
        </>
    );
}
