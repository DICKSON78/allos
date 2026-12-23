import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { MonthGrid, MonthNav } from '@/components/office/month';
import { Board } from '@/components/office/project/board';
import { ProjectChat } from '@/components/office/project/chat';
import {
    choices,
    projectFields,
    taskFields,
    taskKinds,
} from '@/components/office/project/fields';
import { TaskList } from '@/components/office/project/list';
import { Overview } from '@/components/office/project/overview';
import { PaceBar } from '@/components/office/project/pace';
import { Sprints } from '@/components/office/project/sprints';
import { Timeline } from '@/components/office/project/timeline';
import type { ProjectProps } from '@/components/office/project/types';
import {
    ActionButton,
    DataTable,
    FileLinks,
    PageHeader,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDateTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

const views = {
    overview: ['Overview', 'Info'],
    board: ['Board', 'Kanban'],
    list: ['List', 'ListChecks'],
    sprints: ['Sprints', 'Target'],
    timeline: ['Timeline', 'Path'],
    calendar: ['Calendar', 'CalendarBlank'],
    chat: ['Chat', 'ChatsCircle'],
    files: ['Files', 'Paperclip'],
} satisfies Record<string, [string, IconName]>;

type View = keyof typeof views;

const noFilter = {
    text: '',
    assignee: '',
    label: '',
    kind: '',
    sprint: '',
};

export default function ProjectPage(props: ProjectProps) {
    const { user, can } = usePage().props.auth;
    const { project, tasks, milestones, sprints, canManage, canContribute } =
        props;
    const url = `/office/projects/${project.id}`;
    const given = new URLSearchParams(usePage().url.split('?')[1]).get('view');
    const [view, setView] = useState<View>(
        given && given in views ? (given as View) : 'board',
    );
    const [month, setMonth] = useState(isoDate().slice(0, 7));
    const [filter, setFilter] = useState(noFilter);
    const shown = useMemo(
        () =>
            tasks.filter(
                (x) =>
                    (!filter.text ||
                        `${project.key}-${x.number} ${x.title}`
                            .toLowerCase()
                            .includes(filter.text.toLowerCase())) &&
                    (!filter.assignee ||
                        String(x.assignee_id ?? 'none') === filter.assignee) &&
                    (!filter.label ||
                        x.labels?.some((l) => String(l.id) === filter.label)) &&
                    (!filter.kind || x.kind === filter.kind) &&
                    (!filter.sprint ||
                        String(x.sprint_id ?? 'none') === filter.sprint),
            ),
        [tasks, filter, project.key],
    );
    const open = (v: View) => {
        setView(v);
        // Keeps the view when somebody reloads, shares the address or goes back.
        router.replace({
            url: `${url}?view=${v}`,
            preserveState: true,
            preserveScroll: true,
        });
    };
    const select = (
        name: keyof typeof noFilter,
        all: string,
        options: Option[],
        none?: string,
    ) => (
        <select
            className="form-select w-auto!"
            aria-label={t(all)}
            value={filter[name]}
            onChange={(e) => setFilter({ ...filter, [name]: e.target.value })}
        >
            <option value="">{t(all)}</option>
            {none && <option value="none">{t(none)}</option>}
            {options.map((o) => (
                <option key={o.id} value={o.id}>
                    {o.name}
                </option>
            ))}
        </select>
    );

    return (
        <>
            <PageHeader
                title={project.name}
                subtitle={project.client?.name ?? t('Internal project')}
                icon="Kanban"
                back="/office/projects"
                badge={
                    <>
                        <Status value={project.status} />
                        {project.health && <Status value={project.health} />}
                    </>
                }
            >
                <a href={`${url}/export`} className="btn-outline">
                    <Icon name="DownloadSimple" size={16} />
                    CSV
                </a>
                {canManage && (
                    <FormDialog
                        trigger={t('Edit')}
                        icon="PencilSimple"
                        variant="outline"
                        wide
                        title={t('Edit project')}
                        fields={projectFields(props.users, props.clients)}
                        initial={{
                            name: project.name,
                            key: project.key,
                            description: project.description,
                            status: project.status,
                            starts_on: project.starts_on,
                            due_on: project.due_on,
                            client_id: project.client_id,
                            owner_id: project.owner_id,
                            budget: project.budget ?? 0,
                            hour_cost: project.hour_cost ?? 0,
                            is_template: project.is_template,
                            notify_chat: project.notify_chat,
                            member_ids: project.members.map((m) => m.id),
                        }}
                        action={url}
                        method="put"
                    />
                )}
                {canContribute && (
                    <FormDialog
                        trigger={t('New task')}
                        icon="Plus"
                        wide
                        title={t('New task')}
                        fields={taskFields({
                            projectKey: project.key,
                            members: project.members.filter(
                                (m) => m.pivot.role !== 'viewer',
                            ),
                            milestones,
                            sprints: sprints.filter(
                                (s) => s.status !== 'closed',
                            ),
                            labels: props.labels,
                            others: tasks,
                        })}
                        action={`${url}/tasks`}
                        submit="Create task"
                    />
                )}
            </PageHeader>

            {!project.is_template && <PaceBar pace={props.pace} />}

            <Tabs<View>
                name={t('Project views')}
                className="mb-5"
                active={view}
                onChange={open}
                items={(Object.keys(views) as View[]).filter((key) => key !== 'chat' || can.includes('open.chat')).map((key) => ({
                    key,
                    label: views[key][0],
                    icon: views[key][1],
                }))}
            />

            {['board', 'list', 'timeline', 'calendar'].includes(view) && (
                <div className="mb-4 flex flex-wrap items-center gap-2.5">
                    <input
                        type="search"
                        className="form-input max-w-56"
                        placeholder={t('Find a task')}
                        aria-label={t('Find a task')}
                        value={filter.text}
                        onChange={(e) =>
                            setFilter({ ...filter, text: e.target.value })
                        }
                    />
                    {tasks.some((x) => x.assignee_id === user.id) && (
                        <button
                            type="button"
                            className="tab"
                            aria-pressed={filter.assignee === String(user.id)}
                            onClick={() =>
                                setFilter({
                                    ...filter,
                                    assignee:
                                        filter.assignee === String(user.id)
                                            ? ''
                                            : String(user.id),
                                })
                            }
                        >
                            <Icon name="User" size={14} /> {t('Only mine')}
                        </button>
                    )}
                    {select(
                        'assignee',
                        'Everybody',
                        project.members,
                        'Nobody yet',
                    )}
                    {props.labels.length > 0 &&
                        select('label', 'All labels', props.labels)}
                    {select('kind', 'All types', choices(taskKinds))}
                    {sprints.length > 0 &&
                        select('sprint', 'All sprints', sprints, 'Backlog')}
                    {shown.length < tasks.length && (
                        <button
                            type="button"
                            className="text-xs text-(--o-primary-dark) hover:underline"
                            onClick={() => setFilter(noFilter)}
                        >
                            {t(':n of :all shown. Show all', {
                                n: shown.length,
                                all: tasks.length,
                            })}
                        </button>
                    )}
                </div>
            )}

            {view === 'overview' && (
                <Overview
                    {...props}
                    onPerson={(id) => {
                        setFilter({ ...noFilter, assignee: id });
                        open('list');
                    }}
                />
            )}
            {view === 'board' && (
                <Board
                    tasks={shown}
                    projectKey={project.key}
                    editable={canContribute}
                />
            )}
            {view === 'list' && <TaskList {...props} tasks={shown} />}
            {view === 'sprints' && <Sprints {...props} />}
            {view === 'timeline' && (
                <Timeline
                    tasks={shown}
                    milestones={milestones}
                    editable={canContribute}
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
                            ...shown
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
            {view === 'chat' && project.channel && can.includes('open.chat') && (
                <ProjectChat channelId={project.channel.id} />
            )}
            {view === 'files' && <Files {...props} />}
        </>
    );
}

function Files({
    project,
    tasks,
    files,
    canManage,
    canContribute,
}: ProjectProps) {
    const { user } = usePage().props.auth;

    return (
        <>
            {canContribute && (
                <div className="mb-4">
                    <FormDialog
                        trigger={t('Upload a file')}
                        icon="UploadSimple"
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
                        action={`/office/projects/${project.id}/files`}
                        submit="Upload"
                    />
                </div>
            )}
            <DataTable
                rows={files}
                icon="Paperclip"
                empty={t('No files yet. Files on tasks show up here too.')}
                columns={[
                    { label: 'File', cell: (f) => <FileLinks files={[f]} /> },
                    {
                        label: 'Belongs to',
                        cell: (f) => {
                            const task = f.attachable_type.endsWith('Task')
                                ? tasks.find((x) => x.id === f.attachable_id)
                                : null;

                            return task ? (
                                <Link
                                    href={`/office/tasks/${task.id}`}
                                    className="text-(--o-primary-dark) hover:underline"
                                >
                                    {project.key}-{task.number} {task.title}
                                </Link>
                            ) : (
                                t('Project')
                            );
                        },
                    },
                    {
                        label: 'Added',
                        cell: (f) =>
                            `${formatDateTime(f.created_at ?? null)}, ${f.user?.name ?? '–'}`,
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (f) =>
                            canContribute &&
                            (canManage || f.user?.id === user.id) && (
                                <ActionButton
                                    href={`/office/${f.attachable_type.endsWith('Task') ? 'tasks' : 'projects'}/${f.attachable_id}/files/${f.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this file?')}
                                />
                            ),
                    },
                ]}
            />
        </>
    );
}
