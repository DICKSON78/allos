import { router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { taskFields, taskStatuses } from '@/components/office/project-fields';
import {
    ActionButton,
    Avatar,
    FileLinks,
    PageHeader,
    Panel,
    Status,
} from '@/components/office/ui';
import { formatDate, formatDateTime, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Activity } from '@/pages/office/projects/show';
import type { Attachment, Option, Person, Task } from '@/types/office';

type Props = {
    task: Omit<Task, 'project'> & {
        creator_id: number | null;
        creator: Person | null;
        project: {
            id: number;
            name: string;
            key: string;
            owner_id: number;
            members: Person[];
            milestones: Option[];
        };
        checklist: { id: number; title: string; done: boolean }[];
        attachments: Attachment[];
        comments: {
            id: number;
            body: string;
            user: Person;
            created_at: string;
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
    canContribute: boolean;
};

export default function TaskPage({ task, canContribute }: Props) {
    const { user, can } = usePage().props.auth;
    const url = `/office/tasks/${task.id}`;
    const fields = {
        title: task.title,
        description: task.description,
        status: task.status,
        priority: task.priority,
        assignee_id: task.assignee_id,
        due_on: task.due_on,
        milestone_id: task.milestone_id,
    };
    const canDelete =
        canContribute &&
        (task.creator_id === user.id ||
            task.project.owner_id === user.id ||
            can.includes('projects.view-all'));
    const minutes = task.time_logs.reduce((sum, l) => sum + l.minutes, 0);

    return (
        <>
            <PageHeader
                title={task.title}
                subtitle={`${task.project.key}-${task.number} · ${task.project.name}`}
                icon="ClipboardText"
                back={`/office/projects/${task.project.id}`}
                badge={<Status value={task.priority} />}
            >
                {canContribute && (
                    <FormDialog
                        trigger={t('Edit')}
                        icon="PencilSimple"
                        variant="outline"
                        title={t('Edit task')}
                        fields={taskFields(
                            task.project.members,
                            task.project.milestones,
                        )}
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
                                    <div className="min-w-0">
                                        <p>
                                            <span className="font-semibold">
                                                {c.user.name}
                                            </span>{' '}
                                            <span className="text-xs text-(--o-muted)">
                                                {formatDateTime(c.created_at)}
                                            </span>
                                        </p>
                                        <p className="break-words whitespace-pre-line">
                                            {c.body}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        {canContribute && (
                            <QuickAdd
                                action={`${url}/comments`}
                                name="body"
                                placeholder={t('Write a comment')}
                                button={t('Comment')}
                                multiline
                            />
                        )}
                    </Panel>

                    <Panel title={t('Activity')} icon="Clock">
                        <Activity items={[...task.activities].reverse()} />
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
                                        { preserveScroll: true },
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
                                ['Due', formatDate(task.due_on)],
                                ['Milestone', task.milestone?.name ?? '–'],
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
                        <div className="flex flex-col items-start gap-2">
                            <FileLinks files={task.attachments} />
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
                            canContribute && (
                                <FormDialog
                                    trigger={t('Log time')}
                                    icon="Plus"
                                    small
                                    variant="outline"
                                    title={t('Log time')}
                                    fields={[
                                        {
                                            name: 'hours',
                                            label: 'Hours',
                                            type: 'number',
                                            step: '0.05',
                                            min: '0.05',
                                            max: '24',
                                            required: true,
                                            half: true,
                                        },
                                        {
                                            name: 'worked_on',
                                            label: 'Date',
                                            type: 'date',
                                            required: true,
                                            half: true,
                                        },
                                        { name: 'note', label: 'Note' },
                                    ]}
                                    initial={{ worked_on: isoDate() }}
                                    action={`${url}/time`}
                                />
                            )
                        }
                    >
                        <p className="text-xl font-semibold">
                            {(minutes / 60).toFixed(1)} h
                        </p>
                        <ul className="mt-3 space-y-2 text-xs text-(--o-muted)">
                            {task.time_logs.map((l) => (
                                <li key={l.id}>
                                    {formatDate(l.worked_on)} · {l.user.name} ·{' '}
                                    {(l.minutes / 60).toFixed(1)} h
                                    {l.note && ` · ${l.note}`}{' '}
                                    {canContribute &&
                                        (l.user.id === user.id ||
                                            task.project.owner_id === user.id ||
                                            can.includes(
                                                'projects.view-all',
                                            )) && (
                                            <ActionButton
                                                href={`${url}/time/${l.id}`}
                                                method="delete"
                                                icon="Trash"
                                                title={t('Delete')}
                                                confirm={t(
                                                    'Remove this time entry?',
                                                )}
                                            />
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

function QuickAdd({
    action,
    name,
    placeholder,
    button,
    multiline,
}: {
    action: string;
    name: string;
    placeholder: string;
    button: string;
    multiline?: boolean;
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
