import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Body } from '@/components/office/chat/body';
import { EmojiPicker, remember } from '@/components/office/chat/emoji';
import { Popover } from '@/components/office/chat/popover';
import { StatusMark } from '@/components/office/chat/status';
import { useShared } from '@/components/office/chat/types';
import type { Message, TaskCard } from '@/components/office/chat/types';
import { Avatar, Modal, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatTime } from '@/lib/format';
import { joinCall, useCall } from '@/lib/call';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type MessageActions = {
    me: number;
    canPost: boolean;
    names: string[];
    react: (m: Message, emoji: string) => void;
    pin: (m: Message) => void;
    save: (m: Message) => void;
    remind: (m: Message) => void;
    unread: (m: Message) => void;
    copy: (m: Message) => void;
    edit: (m: Message, body: string) => Promise<unknown>;
    remove: (m: Message) => void;
    task?: (m: Message) => void;
};

/** What a message says and carries, without the buttons. */
export function MessageContent({
    message: m,
    names,
}: {
    message: Message;
    names: string[];
}) {
    return (
        <>
            {m.call ? (
                <CallCard call={m.call} />
            ) : (
                m.body && <Body text={m.body} names={names} />
            )}
            {m.edited_at && (
                <span className="text-xs text-(--o-muted)">({t('edited')})</span>
            )}
            {m.tasks.map((task) => (
                <TaskLink key={task.id} task={task} />
            ))}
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
                                    <span className="truncate">{f.name}</span>
                                </span>
                            )}
                        </a>
                    ))}
                </div>
            )}
        </>
    );
}

export function Author({ message: m }: { message: Message }) {
    return m.bot_name ? (
        <>
            <span className="font-semibold">{m.bot_name}</span>
            <span className="rounded bg-(--o-tint) px-1.5 py-0.5 text-[10px] font-semibold text-(--o-muted)">
                {t('App')}
            </span>
        </>
    ) : (
        <>
            <span className="font-semibold">{m.user.name}</span>
            <StatusMark userId={m.user.id} />
        </>
    );
}

export function Face({ message: m }: { message: Message }) {
    return m.bot_name ? (
        <span className="grid size-9 shrink-0 place-items-center rounded-full bg-(--o-tint) text-(--o-primary)">
            <Icon name="Robot" size={20} />
        </span>
    ) : (
        <Avatar name={m.user.name} size={36} />
    );
}

export function MessageRow({
    message: m,
    actions: a,
    onThread,
    marked,
}: {
    message: Message;
    actions: MessageActions;
    onThread?: () => void;
    /** The message somebody followed a link to. */
    marked?: boolean;
}) {
    const { roles } = usePage().props.auth;
    const { emoji } = useShared();
    const [editing, setEditing] = useState<string | null>(null);
    const [open, setOpen] = useState<'react' | 'more' | null>(null);
    const [anchor, setAnchor] = useState<HTMLElement | null>(null);
    const [deleting, setDeleting] = useState(false);
    const mine = m.user.id === a.me;
    const show = (what: 'react' | 'more', e: HTMLElement) => {
        setAnchor(e);
        setOpen(open === what ? null : what);
    };
    const react = (sign: string) => {
        a.react(m, sign);
        remember(sign);
        setOpen(null);
    };
    const menu: [IconName, string, () => void, boolean][] = [
        ['ClockCountdown', 'Remind me later', () => a.remind(m), true],
        ['EnvelopeSimple', 'Mark as unread', () => a.unread(m), true],
        ['LinkSimple', 'Copy link', () => a.copy(m), true],
        ['PushPin', m.pinned_at ? 'Unpin' : 'Pin', () => a.pin(m), a.canPost],
        [
            'ListChecks',
            'Create task',
            () => a.task?.(m),
            !!a.task && !!m.body && !m.call,
        ],
        [
            'PencilSimple',
            'Edit',
            () => setEditing(m.body),
            mine && a.canPost && !m.bot_name && !m.call,
        ],
        [
            'Trash',
            'Delete',
            () => setDeleting(true),
            mine || roles.includes('Admin'),
        ],
    ];

    return (
        <article
            id={`message-${m.id}`}
            className={cn(
                'group relative flex gap-3 px-5 py-2 hover:bg-(--o-bg)',
                marked && 'bg-(--o-primary-light)!',
            )}
        >
            <Face message={m} />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <Author message={m} />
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
                    {m.saved && (
                        <Icon
                            name="BookmarkSimple"
                            label={t('Saved')}
                            className="self-center text-(--o-primary)"
                        />
                    )}
                </p>
                {editing === null ? (
                    <MessageContent message={m} names={a.names} />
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
                            rows={3}
                            maxLength={8000}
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
                    'absolute -top-3 right-4 flex rounded-xl border border-(--o-border) bg-white shadow-sm transition group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:static pointer-coarse:self-start pointer-coarse:border-0 pointer-coarse:opacity-100 pointer-coarse:shadow-none',
                    open ? 'opacity-100' : 'opacity-0',
                )}
            >
                {a.canPost && (
                    <Tool
                        icon="Smiley"
                        name={t('React')}
                        onClick={(e) => show('react', e)}
                    />
                )}
                {onThread && (
                    <Tool
                        icon="ChatCircleText"
                        name={t('Reply in thread')}
                        onClick={onThread}
                        className="pointer-coarse:hidden"
                    />
                )}
                <Tool
                    icon="BookmarkSimple"
                    name={t(m.saved ? 'Remove from saved' : 'Save for later')}
                    onClick={() => a.save(m)}
                    className={cn(
                        'pointer-coarse:hidden',
                        m.saved && 'text-(--o-primary)',
                    )}
                />
                <Tool
                    icon="DotsThree"
                    name={t('More')}
                    onClick={(e) => show('more', e)}
                />
            </div>
            {open === 'react' && (
                <Popover anchor={anchor} onClose={() => setOpen(null)}>
                    <EmojiPicker quick={emoji} onPick={react} />
                </Popover>
            )}
            {open === 'more' && (
                <Popover anchor={anchor} onClose={() => setOpen(null)}>
                    <ul className="w-52">
                        {onThread && (
                            <MenuItem
                                icon="ChatCircleText"
                                onClick={() => {
                                    onThread();
                                    setOpen(null);
                                }}
                                className="pointer-fine:hidden"
                            >
                                {t('Reply in thread')}
                            </MenuItem>
                        )}
                        <MenuItem
                            icon="BookmarkSimple"
                            onClick={() => {
                                a.save(m);
                                setOpen(null);
                            }}
                            className="pointer-fine:hidden"
                        >
                            {t(m.saved ? 'Remove from saved' : 'Save for later')}
                        </MenuItem>
                        {menu
                            .filter(([, , , allowed]) => allowed)
                            .map(([icon, name, run]) => (
                                <MenuItem
                                    key={name}
                                    icon={icon}
                                    onClick={() => {
                                        setOpen(null);
                                        run();
                                    }}
                                >
                                    {t(name)}
                                </MenuItem>
                            ))}
                    </ul>
                </Popover>
            )}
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

export function MenuItem({
    icon,
    onClick,
    children,
    className,
}: {
    icon: IconName;
    onClick: () => void;
    children: ReactNode;
    className?: string;
}) {
    return (
        <li className={className}>
            <button
                type="button"
                onClick={onClick}
                className="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left hover:bg-(--o-tint)"
            >
                <Icon name={icon} size={16} className="text-(--o-primary)" />
                {children}
            </button>
        </li>
    );
}

function Tool({
    icon,
    name,
    onClick,
    className,
}: {
    icon: IconName;
    name: string;
    onClick: (button: HTMLElement) => void;
    className?: string;
}) {
    return (
        <button
            type="button"
            title={name}
            aria-label={name}
            onClick={(e) => onClick(e.currentTarget)}
            className={cn(
                'p-2 text-(--o-muted) hover:text-(--o-primary)',
                className,
            )}
        >
            <Icon name={icon} size={16} />
        </button>
    );
}

function TaskLink({ task }: { task: TaskCard }) {
    return (
        <Link
            href={`/office/tasks/${task.id}`}
            className="mt-2 block max-w-md rounded-2xl border border-(--o-border) border-l-4 border-l-(--o-primary) bg-white p-3 hover:bg-(--o-tint)"
        >
            <span className="flex items-start justify-between gap-3">
                <span className="min-w-0">
                    <span className="block text-xs text-(--o-muted)">
                        {task.code} · {task.project}
                    </span>
                    <span
                        className={cn(
                            'block font-semibold',
                            task.status === 'done' && 'line-through',
                        )}
                    >
                        {task.title}
                    </span>
                </span>
                <Status value={task.status} />
            </span>
            <span className="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-(--o-muted)">
                <span className="inline-flex items-center gap-1.5">
                    <Icon name="User" />
                    {task.assignee?.name ?? t('Nobody yet')}
                </span>
                {task.due_on && (
                    <span className="inline-flex items-center gap-1.5">
                        <Icon name="CalendarBlank" />
                        {formatDate(task.due_on)}
                    </span>
                )}
            </span>
        </Link>
    );
}

function CallCard({ call }: { call: NonNullable<Message['call']> }) {
    const current = useCall();
    const inside = current?.id === call.id;
    const minutes = call.ended_at
        ? Math.max(
              1,
              Math.round(
                  (Date.parse(call.ended_at) - Date.parse(call.started_at)) /
                      60000,
              ),
          )
        : 0;

    return (
        <div className="mt-1 flex max-w-md flex-wrap items-center gap-3 rounded-2xl border border-(--o-border) bg-white p-3">
            <span
                className={cn(
                    'grid size-10 place-items-center rounded-full',
                    call.ended_at
                        ? 'bg-(--o-tint) text-(--o-muted)'
                        : 'bg-(--o-primary) text-white',
                )}
            >
                <Icon name="PhoneCall" size={20} />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block font-semibold">
                    {t(call.ended_at ? 'The call has ended' : 'Call')}
                </span>
                <span className="block text-xs text-(--o-muted)">
                    {call.ended_at
                        ? t(minutes === 1 ? 'One minute' : ':n minutes', {
                              n: minutes,
                          })
                        : call.people.map((p) => p.name).join(', ') ||
                          t('Nobody is there now')}
                </span>
            </span>
            {!call.ended_at && !inside && (
                <button
                    type="button"
                    className="btn-primary btn-xs"
                    onClick={() => void joinCall(call.id)}
                >
                    {t('Join')}
                </button>
            )}
        </div>
    );
}
