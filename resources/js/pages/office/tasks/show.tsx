import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { taskFields, taskStatuses } from '@/components/office/project/fields';
import { ActivityFeed } from '@/components/office/project/overview';
import { LabelChips, hours } from '@/components/office/project/parts';
import { Tick, setTaskStatus } from '@/components/office/project/tick';
import { TimeDialog } from '@/components/office/project/time-dialog';
import {
    ActionButton,
    Avatar,
    FileLinks,
    PageHeader,
    Panel,
    Status,
    showErrors,
} from '@/components/office/ui';
import { formatDate, formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type {
    Attachment,
    Label,
    Option,
    Person,
    Sprint,
    Task,
    TaskLink,
} from '@/types/office';

type Props = {
    task: Omit<Task, 'project'> & {
        creator_id: number | null;
        creator: Person | null;
        project: {
            id: number;
            name: string;
            key: string;
            owner_id: number;
            members: (Person & { pivot: { role: string } })[];
            milestones: Option[];
            labels: Label[];
        };
        sprint: Sprint | null;
        blocking: TaskLink[];
        subtasks: (TaskLink & { assignee: Person | null })[];
        watchers: Person[];
        message: { id: number; channel_id: number } | null;
        checklist: { id: number; title: string; done: boolean }[];
        attachments: Attachment[];
        comments: {
            id: number;
            body: string;
            user: Person;
            created_at: string;
            edited_at: string | null;
        }[];
        time_logs: {
            id: number;
            minutes: number;
            worked_on: string;
            note: string | null;
            user: Person;
        }[];
        activities: {
            id: number;
            description: string;
            user: Person | null;
            created_at: string;
        }[];
    };
    sprints: Option[];
    others: (TaskLink & { parent_id: number | null })[];
    canContribute: boolean;
    canManage: boolean;
};

export default function TaskPage({
    task,
    sprints,
    others,
    canContribute,
    canManage,
}: Props) {
    const { timer, auth } = usePage().props;
    const { user } = auth;
    const context = {
        projectKey: task.project.key,
        members: task.project.members.filter(
            (m) => m.pivot.role !== 'viewer',
        ),
        milestones: task.project.milestones,
        labels: task.project.labels,
        sprints,
        others,
    };
    const running = timer?.task_id === task.id;
    const following = task.watchers.some((w) => w.id === user.id);
    const url = `/office/tasks/${task.id}`;
    const fields = {
        title: task.title,
        description: task.description,
        status: task.status,
        priority: task.priority,
        assignee_id: task.assignee_id,
        due_on: task.due_on,
        milestone_id: task.milestone_id,
        sprint_id: task.sprint_id,
        parent_id: task.parent_id,
        kind: task.kind,
        starts_on: task.starts_on,
        estimate_hours: task.estimate_minutes / 60 || null,
        repeats: task.repeats,
        label_ids: task.labels?.map((l) => l.id) ?? [],
        blocker_ids: task.blockers?.map((b) => b.id) ?? [],
    };
    const canDelete =
        canContribute &&
        (task.creator_id === user.id || canManage);
    const minutes = task.time_logs.reduce((sum, l) => sum + l.minutes, 0);

    return (
        <>
            <PageHeader
                title={task.title}
                subtitle={`${task.project.key}-${task.number} · ${task.project.name}`}
                icon="ClipboardText"
                back={`/office/projects/${task.project.id}`}
                badge={
                    <>
                        <Status value={task.priority} />
                        {task.kind !== 'task' && <Status value={task.kind} />}
                    </>
                }
            >
                {canContribute && (
                    <button
                        type="button"
                        className={
                            task.status === 'done'
                                ? 'btn-outline'
                                : 'btn-primary'
                        }
                        onClick={() =>
                            setTaskStatus(
                                task.id,
                                task.status === 'done' ? 'in_progress' : 'done',
                            )
                        }
                    >
                        <Icon
                            name={
                                task.status === 'done'
                                    ? 'ArrowUUpLeft'
                                    : 'Check'
                            }
                            size={16}
                        />
                        {t(
                            task.status === 'done'
                                ? 'Open it again'
                                : 'Mark as finished',
                        )}
                    </button>
                )}
                {canContribute && (
                    <button
                        type="button"
                        className={running ? 'btn-danger' : 'btn-outline'}
                        onClick={() =>
                            router.post(
                                running ? '/office/timer/stop' : `${url}/timer`,
                                {},
                                { preserveScroll: true, onError: showErrors },
                            )
                        }
                    >
                        <Icon name={running ? 'Stop' : 'Play'} size={16} />
                        {t(running ? 'Stop the clock' : 'Start the clock')}
                    </button>
                )}
                <button
                    type="button"
                    className="btn-outline"
                    aria-pressed={following}
                    title={t('Followers hear about new comments')}
                    onClick={() =>
                        router.post(`${url}/watch`, {}, { preserveScroll: true })
                    }
                >
                    <Icon name={following ? 'EyeSlash' : 'Eye'} size={16} />
                    {t(following ? 'Unfollow' : 'Follow')}
                </button>
                {canContribute && (
                    <FormDialog
                        trigger={t('Edit')}
                        icon="PencilSimple"
                        variant="outline"
                        title={t('Edit task')}
                        wide
                        fields={taskFields(context)}
                        initial={fields}
                        action={url}
                        method="put"
                    />
                )}
                {canDelete && (
                    <ActionButton
                        href={url}
                        method="delete"
                        icon="Trash"
                        confirm={t(
                            'Delete this task with its comments, files and logged time?',
                        )}
                    >
                        {t('Delete')}
                    </ActionButton>
                )}
            </PageHeader>

            <div className="grid items-start gap-5 xl:grid-cols-[1fr_340px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Description')} icon="FileText">
                        <p className="whitespace-pre-line">
                            {task.description || (
                                <span className="text-(--o-muted)">
                                    {t('No description.')}
                                </span>
                            )}
                        </p>
                    </Panel>

                    {!task.parent_id && (
                        <Panel
                            title={t('Subtasks')}
                            icon="TreeStructure"
                            actions={
                                canContribute && (
                                    <FormDialog
                                        trigger={t('Add')}
                                        icon="Plus"
                                        small
                                        wide
                                        variant="outline"
                                        title={t('New subtask')}
                                        fields={taskFields({
                                            ...context,
                                            others,
                                        }).filter(
                                            (f) => f.name !== 'parent_id',
                                        )}
                                        initial={{
                                            milestone_id: task.milestone_id,
                                            sprint_id: task.sprint_id,
                                        }}
                                        extra={{ parent_id: task.id }}
                                        action={`/office/projects/${task.project.id}/tasks`}
                                    />
                                )
                            }
                        >
                            <TaskLinks
                                items={task.subtasks}
                                tickable={canContribute}
                                projectKey={task.project.key}
                            />
                        </Panel>
                    )}

                    {(!!task.blockers?.length || task.blocking.length > 0) && (
                        <Panel title={t('Order of work')} icon="Path">
                            {!!task.blockers?.length && (
                                <>
                                    <p className="form-label">
                                        {t('This task waits for')}
                                    </p>
                                    <TaskLinks
                                        items={task.blockers}
                                        projectKey={task.project.key}
                                    />
                                </>
                            )}
                            {task.blocking.length > 0 && (
                                <div className="mt-3">
                                    <p className="form-label">
                                        {t('Waiting for this task')}
                                    </p>
                                    <TaskLinks
                                        items={task.blocking}
                                        projectKey={task.project.key}
                                    />
                                </div>
                            )}
                        </Panel>
                    )}

                    <Panel title={t('Checklist')} icon="ListChecks">
                        <ul className="space-y-1">
                            {task.checklist.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center gap-3"
                                >
                                    <label className="flex flex-1 items-center gap-3 py-1.5">
                                        <input
                                            type="checkbox"
                                            className="size-4 accent-(--o-primary)"
                                            checked={item.done}
                                            disabled={!canContribute}
                                            onChange={() =>
                                                router.post(
                                                    `${url}/checklist/${item.id}/toggle`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        />
                                        <span
                                            className={cn(
                                                item.done &&
                                                    'text-(--o-muted) line-through',
                                            )}
                                        >
                                            {item.title}
                                        </span>
                                    </label>
                                    {canContribute && (
                                        <button
                                            type="button"
                                            aria-label={t('Remove :item', {
                                                item: item.title,
                                            })}
                                            className="p-1 text-(--o-muted) hover:text-(--o-danger)"
                                            onClick={() =>
                                                router.delete(
                                                    `${url}/checklist/${item.id}`,
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Icon name="X" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canContribute && (
                            <QuickAdd
                                action={`${url}/checklist`}
                                name="title"
                                placeholder={t('Add an item')}
                                button={t('Add')}
                            />
                        )}
                    </Panel>

                    <Panel title={t('Comments')} icon="ChatCircleText">
                        <ul className="space-y-5">
                            {task.comments.map((c) => (
                                <li key={c.id} className="flex gap-3">
                                    <Avatar name={c.user.name} />
                                    <div className="min-w-0 flex-1">
                                        <p>
                                            <span className="font-semibold">
                                                {c.user.name}
                                            </span>{' '}
                                            <span className="text-xs text-(--o-muted)">
                                                {formatDateTime(c.created_at)}
                                                {c.edited_at &&
                                                    ` · ${t('edited')}`}
                                            </span>
                                        </p>
                                        <p className="break-words whitespace-pre-line">
                                            {c.body}
                                        </p>
                                    </div>
                                    {canContribute && (
                                        <span className="flex h-fit gap-1.5">
                                            {c.user.id === user.id && (
                                                <FormDialog
                                                    icon="PencilSimple"
                                                    small
                                                    variant="outline"
                                                    triggerTitle={t('Edit')}
                                                    title={t('Edit comment')}
                                                    fields={[
                                                        {
                                                            name: 'body',
                                                            label: 'Comment',
                                                            type: 'textarea',
                                                            required: true,
                                                        },
                                                    ]}
                                                    initial={{ body: c.body }}
                                                    action={`${url}/comments/${c.id}`}
                                                    method="put"
                                                />
                                            )}
                                            {(c.user.id === user.id ||
                                                canManage) && (
                                                <ActionButton
                                                    href={`${url}/comments/${c.id}`}
                                                    method="delete"
                                                    icon="Trash"
                                                    title={t('Delete')}
                                                    confirm={t(
                                                        'Delete this comment?',
                                                    )}
                                                />
                                            )}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canContribute && (
                            <QuickAdd
                                action={`${url}/comments`}
                                name="body"
                                placeholder={t('Write a comment')}
                                button={t('Comment')}
                                people={task.project.members.filter(
                                    (m) => m.id !== user.id,
                                )}
                                multiline
                            />
                        )}
                    </Panel>

                    <Panel title={t('Activity')} icon="Clock">
                        <ActivityFeed items={[...task.activities].reverse()} />
                    </Panel>
                </div>

                <div className="grid gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <label className="block">
                            <span className="form-label">{t('Status')}</span>
                            <select
                                className="form-select"
                                value={task.status}
                                disabled={!canContribute}
                                onChange={(e) =>
                                    router.put(
                                        url,
                                        { ...fields, status: e.target.value },
                                        {
                                            preserveScroll: true,
                                            onError: showErrors,
                                        },
                                    )
                                }
                            >
                                {taskStatuses.map((s) => (
                                    <option key={s} value={s}>
                                        {label(s)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <dl className="mt-4 space-y-3">
                            {[
                                ['Assignee', task.assignee?.name ?? '–'],
                                ['Start', formatDate(task.starts_on)],
                                ['Due', formatDate(task.due_on)],
                                ['Milestone', task.milestone?.name ?? '–'],
                                ['Sprint', task.sprint?.name ?? '–'],
                                [
                                    'Repeats',
                                    task.repeats ? label(task.repeats) : '–',
                                ],
                                ['Created by', task.creator?.name ?? '–'],
                            ].map(([k, v]) => (
                                <div
                                    key={k}
                                    className="flex justify-between gap-4"
                                >
                                    <dt className="text-(--o-muted)">{t(k)}</dt>
                                    <dd className="text-right font-medium">
                                        {v}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {task.parent && (
                            <p className="mt-3 border-t border-(--o-border) pt-3">
                                <span className="text-(--o-muted)">
                                    {t('Part of')}
                                </span>{' '}
                                <Link
                                    href={`/office/tasks/${task.parent.id}`}
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {task.parent.title}
                                </Link>
                            </p>
                        )}
                        <LabelChips labels={task.labels} className="mt-3" />
                        {task.message && (
                            <Link
                                href={`/office/chat/${task.message.channel_id}`}
                                className="mt-3 inline-flex items-center gap-1.5 text-(--o-primary-dark) hover:underline"
                            >
                                <Icon name="ChatsCircle" />
                                {t('Made from a chat message')}
                            </Link>
                        )}
                        {task.watchers.length > 0 && (
                            <p className="mt-3 text-xs text-(--o-muted)">
                                {t('Followed by :names', {
                                    names: task.watchers
                                        .map((w) => w.name)
                                        .join(', '),
                                })}
                            </p>
                        )}
                    </Panel>
                    <Panel
                        title={t('Files')}
                        icon="Paperclip"
                        actions={
                            canContribute && (
                                <FormDialog
                                    trigger={t('Upload')}
                                    icon="UploadSimple"
                                    small
                                    variant="outline"
                                    title={t('Upload a file')}
                                    fields={[
                                        {
                                            name: 'file',
                                            label: 'File',
                                            type: 'file',
                                            required: true,
                                            hint: 'Up to 20 MB.',
                                        },
                                    ]}
                                    action={`${url}/files`}
                                    submit="Upload"
                                />
                            )
                        }
                    >
                        <div className="flex flex-col gap-2">
                            {task.attachments.map((f) => (
                                <div
                                    key={f.id}
                                    className="flex items-center justify-between gap-2"
                                >
                                    <FileLinks files={[f]} />
                                    {canContribute &&
                                        (canManage ||
                                            f.user?.id === user.id) && (
                                            <ActionButton
                                                href={`${url}/files/${f.id}`}
                                                method="delete"
                                                icon="Trash"
                                                title={t('Remove')}
                                                confirm={t('Remove this file?')}
                                            />
                                        )}
                                </div>
                            ))}
                            {task.attachments.length === 0 && (
                                <p className="text-(--o-muted)">
                                    {t('No files.')}
                                </p>
                            )}
                        </div>
                    </Panel>
                    <Panel
                        title={t('Time')}
                        icon="Timer"
                        actions={
                            canContribute && <TimeDialog task={task.id} />
                        }
                    >
                        <p className="text-xl font-semibold">
                            {hours(minutes)}
                            {task.estimate_minutes > 0 && (
                                <span
                                    className={cn(
                                        'text-sm font-normal text-(--o-muted)',
                                        minutes > task.estimate_minutes &&
                                            'text-(--o-danger)',
                                    )}
                                >
                                    {' '}
                                    {t('of :h estimated', {
                                        h: hours(task.estimate_minutes),
                                    })}
                                </span>
                            )}
                        </p>
                        <ul className="mt-3 space-y-2 text-xs text-(--o-muted)">
                            {task.time_logs.map((l) => (
                                <li key={l.id}>
                                    {formatDate(l.worked_on)} · {l.user.name} ·{' '}
                                    {hours(l.minutes)}
                                    {l.note && ` · ${l.note}`}{' '}
                                    {canContribute &&
                                        (l.user.id === user.id || canManage) && (
                                            <span className="inline-flex gap-1">
                                            <TimeDialog
                                                task={task.id}
                                                log={l}
                                            />
                                            <ActionButton
                                                href={`${url}/time/${l.id}`}
                                                method="delete"
                                                icon="Trash"
                                                title={t('Delete')}
                                                confirm={t(
                                                    'Remove this time entry?',
                                                )}
                                            />
                                            </span>
                                        )}
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>
        </>
    );
}

function TaskLinks({
    items,
    projectKey,
    tickable,
}: {
    items: (TaskLink & { assignee?: Person | null })[];
    tickable?: boolean;
    projectKey: string;
}) {
    return items.length === 0 ? (
        <p className="text-(--o-muted)">{t('None yet.')}</p>
    ) : (
        <ul className="divide-y divide-(--o-border)">
            {items.map((x) => (
                <li key={x.id} className="flex items-center gap-3 py-2">
                    {tickable && <Tick task={x} size={20} />}
                    <Link
                        href={`/office/tasks/${x.id}`}
                        className="min-w-0 flex-1 hover:text-(--o-primary)"
                    >
                        <span className="mr-2 text-xs text-(--o-muted)">
                            {projectKey}-{x.number}
                        </span>
                        {x.title}
                    </Link>
                    {x.assignee && <Avatar name={x.assignee.name} size={24} />}
                    <Status value={x.status} />
                </li>
            ))}
        </ul>
    );
}

function QuickAdd({
    action,
    name,
    placeholder,
    button,
    multiline,
    people,
}: {
    action: string;
    name: string;
    placeholder: string;
    button: string;
    multiline?: boolean;
    /** People who can be mentioned in the text. */
    people?: Person[];
}) {
    const form = useForm<Record<string, string>>({ [name]: '' });
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(action, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };
    const props = {
        required: true,
        placeholder,
        'aria-label': placeholder,
        value: form.data[name],
        onChange: (e: { target: { value: string } }) =>
            form.setData(name, e.target.value),
    };

    return (
        <form
            onSubmit={send}
            className={cn('mt-4 flex gap-2', multiline && 'flex-col items-end')}
        >
            {multiline ? (
                <textarea {...props} rows={3} className="form-textarea" />
            ) : (
                <input {...props} maxLength={255} className="form-input" />
            )}
            {!!people?.length && (
                <select
                    className="form-select w-auto! self-start"
                    aria-label={t('Mention somebody')}
                    value=""
                    onChange={(e) =>
                        form.setData(
                            name,
                            `${form.data[name].trimEnd()} @${e.target.value} `.trimStart(),
                        )
                    }
                >
                    <option value="">{t('@ Mention somebody')}</option>
                    {people.map((p) => (
                        <option key={p.id} value={p.name}>
                            {p.name}
                        </option>
                    ))}
                </select>
            )}
            <button
                type="submit"
                disabled={form.processing}
                className="btn-primary shrink-0"
            >
                {button}
            </button>
        </form>
    );
}
