import { Link } from '@inertiajs/react';
import { ProjectNav } from '@/components/office/project/parts';
import { DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Task } from '@/types/office';

const views = [
    ['assigned', 'Assigned to me'],
    ['created', 'Created by me'],
    ['following', 'Followed by me'],
];

export default function MyTasks({
    tasks,
    view,
}: {
    tasks: Task[];
    view: string;
}) {
    return (
        <>
            <PageHeader
                title={t('My tasks')}
                subtitle={t('Open tasks, and those you finished this week')}
                icon="ListChecks"
            />
            <ProjectNav />
            <nav className="tabs mb-4" aria-label={t('Which tasks')}>
                {views.map(([key, name]) => (
                    <Link
                        key={key}
                        href={`/office/my-tasks?view=${key}`}
                        className="tab"
                        aria-pressed={view === key}
                    >
                        {t(name)}
                    </Link>
                ))}
            </nav>
            <DataTable
                rows={tasks}
                empty={t('No open tasks here.')}
                columns={[
                    {
                        label: 'Task',
                        cell: (x) => (
                            <Link
                                href={`/office/tasks/${x.id}`}
                                className="font-medium hover:text-(--o-primary)"
                            >
                                <span className="mr-2 text-xs text-(--o-muted)">
                                    {x.project?.key}-{x.number}
                                </span>
                                {x.title}
                            </Link>
                        ),
                    },
                    { label: 'Project', cell: (x) => x.project?.name },
                    ...(view === 'assigned'
                        ? []
                        : [
                              {
                                  label: 'Assignee',
                                  cell: (x: Task) => x.assignee?.name ?? '–',
                              },
                          ]),
                    {
                        label: 'Priority',
                        cell: (x) => <Status value={x.priority} />,
                    },
                    {
                        label: 'Due',
                        cell: (x) => (
                            <span
                                className={
                                    x.due_on &&
                                    x.status !== 'done' &&
                                    x.due_on < isoDate()
                                        ? 'font-medium text-(--o-danger)'
                                        : undefined
                                }
                            >
                                {formatDate(x.due_on)}
                            </span>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (x) => <Status value={x.status} />,
                    },
                ]}
            />
        </>
    );
}
