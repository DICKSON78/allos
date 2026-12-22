import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Board } from '@/components/office/board';
import { FormDialog } from '@/components/office/form';
import { MonthGrid, MonthNav } from '@/components/office/month';
import { projectFields, taskFields } from '@/components/office/project-fields';
import {
    ActionButton,
    Avatar,
    DataTable,
    Empty,
    PageHeader,
    Panel,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDate, formatDateTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person, Task } from '@/types/office';

type Props = {
    project: {
        id: number;
        name: string;
        key: string;
        description: string | null;
        status: string;
        starts_on: string | null;
        due_on: string | null;
        client_id: number | null;
        client: Person | null;
        owner: Person;
        members: (Person & { job_title: string | null })[];
        channel: { id: number; name: string } | null;
    };
    tasks: Task[];
    milestones: {
        id: number;
        name: string;
        due_on: string | null;
        completed_at: string | null;
        tasks_count: number;
        done_count: number;
    }[];
    activities: {
        id: number;
        description: string;
        user: Person | null;
        created_at: string;
    }[];
    minutes: number;
    users: Option[];
    clients: Option[];
    canManage: boolean;
    canContribute: boolean;
};

type View = 'board' | 'list' | 'calendar' | 'details';

export default function ProjectPage({
    project,
    tasks,
    milestones,
    activities,
    minutes,
    users,
    clients,
    canManage,
    canContribute,
}: Props) {
    const [view, setView] = useState<View>('board');
    const [month, setMonth] = useState(isoDate().slice(0, 7));

    return (
        <>
            <PageHeader
                title={project.name}
                subtitle={project.client?.name ?? t('Internal project')}
                icon="Kanban"
                back="/office/projects"
                badge={<Status value={project.status} />}
            >
                {project.channel && (
                    <Link
                        href={`/office/chat/${project.channel.id}`}
                        className="btn-outline"
                    >
                        <Icon name="ChatsCircle" /> {t('Chat')}
                    </Link>
                )}
                {canManage && (
                    <FormDialog
                        trigger={t('Edit')}
                        icon="PencilSimple"
                        variant="outline"
                        title={t('Edit project')}
                        fields={projectFields(users, clients)}
                        initial={{
                            ...pick(project),
                            member_ids: project.members.map((m) => m.id),
                        }}
                        action={`/office/projects/${project.id}`}
                        method="put"
                    />
                )}
                {canContribute && (
                    <FormDialog
                        trigger={t('New task')}
                        icon="Plus"
                        title={t('New task')}
                        fields={taskFields(project.members, milestones)}
                        action={`/office/projects/${project.id}/tasks`}
                        submit="Create task"
                    />
                )}
            </PageHeader>

            <Tabs<View>
                name={t('Project views')}
                className="mb-5"
                active={view}
                onChange={setView}
                items={[
                    { key: 'board', label: 'Board', icon: 'Kanban' },
                    { key: 'list', label: 'List', icon: 'ListChecks' },
                    { key: 'calendar', label: 'Calendar', icon: 'CalendarBlank' },
                    { key: 'details', label: 'Details', icon: 'Info' },
                ]}
            />

            {view === 'board' && (
                <Board tasks={tasks} editable={canContribute} />
            )}

            {view === 'list' && (
                <DataTable
                    rows={tasks}
                    empty={t('No tasks yet.')}
                    columns={[
                        {
                            label: 'Task',
                            cell: (x) => (
                                <Link
                                    href={`/office/tasks/${x.id}`}
                                    className="font-medium hover:text-(--o-primary)"
                                >
                                    <span className="mr-2 text-xs text-(--o-muted)">
                                        {project.key}-{x.number}
                                    </span>
                                    {x.title}
                                </Link>
                            ),
                        },
                        {
                            label: 'Assignee',
                            cell: (x) => x.assignee?.name ?? '–',
                        },
                        {
                            label: 'Milestone',
                            cell: (x) => x.milestone?.name ?? '–',
                        },
                        {
                            label: 'Priority',
                            cell: (x) => <Status value={x.priority} />,
                        },
                        { label: 'Due', cell: (x) => formatDate(x.due_on) },
                        {
                            label: 'Status',
                            cell: (x) => <Status value={x.status} />,
                        },
                    ]}
                />
            )}

            {view === 'calendar' && (
                <>
                    <div className="mb-4">
                        <MonthNav month={month} onChange={setMonth} />
                    </div>
                    <MonthGrid
                        month={month}
                        entries={[
                            ...tasks
                                .filter((x) => x.due_on)
                                .map((x) => ({
                                    key: `t${x.id}`,
                                    from: x.due_on!,
                                    to: x.due_on!,
                                    text: x.title,
                                    href: `/office/tasks/${x.id}`,
                                    tone: 'task' as const,
                                })),
                            ...milestones
                                .filter((m) => m.due_on)
                                .map((m) => ({
                                    key: `m${m.id}`,
                                    from: m.due_on!,
                                    to: m.due_on!,
                                    text: m.name,
                                    tone: 'meeting' as const,
                                })),
                        ]}
                    />
                </>
            )}

            {view === 'details' && (
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <div className="grid gap-5">
                        <Panel title={t('About')} icon="Info">
                            {project.description && (
                                <p className="mb-4 whitespace-pre-line">
                                    {project.description}
                                </p>
                            )}
                            <dl className="grid grid-cols-2 gap-4">
                                {[
                                    ['Owner', project.owner.name],
                                    ['Start', formatDate(project.starts_on)],
                                    ['Due', formatDate(project.due_on)],
                                    [
                                        'Time logged',
                                        `${(minutes / 60).toFixed(1)} h`,
                                    ],
                                ].map(([k, v]) => (
                                    <div key={k}>
                                        <dt className="text-xs text-(--o-muted)">
                                            {t(k)}
                                        </dt>
                                        <dd className="font-medium">{v}</dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                        <Panel
                            title={t('Milestones')}
                            icon="Flag"
                            actions={
                                canManage && (
                                    <FormDialog
                                        trigger={t('Add')}
                                        icon="Plus"
                                        small
                                        variant="outline"
                                        title={t('New milestone')}
                                        fields={[
                                            {
                                                name: 'name',
                                                label: 'Name',
                                                required: true,
                                            },
                                            {
                                                name: 'due_on',
                                                label: 'Due',
                                                type: 'date',
                                            },
                                        ]}
                                        action={`/office/projects/${project.id}/milestones`}
                                    />
                                )
                            }
                        >
                            {milestones.length === 0 && (
                                <Empty message={t('No milestones yet.')} />
                            )}
                            <ul className="divide-y divide-(--o-border)">
                                {milestones.map((m) => (
                                    <li
                                        key={m.id}
                                        className="flex items-center gap-3 py-3"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">
                                                {m.name}
                                            </p>
                                            <p className="text-xs text-(--o-muted)">
                                                {formatDate(m.due_on)} ·{' '}
                                                {t(':done of :all tasks done', {
                                                    done: m.done_count,
                                                    all: m.tasks_count,
                                                })}
                                            </p>
                                        </div>
                                        {m.completed_at && (
                                            <Status value="completed" />
                                        )}
                                        {canManage && (
                                            <>
                                                <ActionButton
                                                    href={`/office/projects/${project.id}/milestones/${m.id}/toggle`}
                                                    icon={
                                                        m.completed_at
                                                            ? 'ArrowUUpLeft'
                                                            : 'Check'
                                                    }
                                                    title={t(
                                                        m.completed_at
                                                            ? 'Reopen'
                                                            : 'Mark as completed',
                                                    )}
                                                />
                                                <ActionButton
                                                    href={`/office/projects/${project.id}/milestones/${m.id}`}
                                                    method="delete"
                                                    icon="Trash"
                                                    title={t('Delete')}
                                                    confirm={t(
                                                        'Delete this milestone? Its tasks stay in the project.',
                                                    )}
                                                />
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                        <Panel title={t('Members')} icon="UsersThree">
                            <ul className="grid gap-3 sm:grid-cols-2">
                                {project.members.map((m) => (
                                    <li
                                        key={m.id}
                                        className="flex items-center gap-3"
                                    >
                                        <Avatar name={m.name} />
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium">
                                                {m.name}
                                            </span>
                                            <span className="block truncate text-xs text-(--o-muted)">
                                                {m.job_title}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    </div>
                    <Panel title={t('Activity')} icon="Clock">
                        <Activity items={activities} />
                    </Panel>
                </div>
            )}
        </>
    );
}

function pick(p: Props['project']) {
    const { name, key, description, status, starts_on, due_on, client_id } = p;

    return { name, key, description, status, starts_on, due_on, client_id };
}

export function Activity({ items }: { items: Props['activities'] }) {
    return (
        <ul className="space-y-3.5">
            {items.map((a) => (
                <li key={a.id}>
                    <span className="font-medium">
                        {a.user?.name ?? t('System')}
                    </span>{' '}
                    {a.description}
                    <span className="block text-xs text-(--o-muted)">
                        {formatDateTime(a.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}
