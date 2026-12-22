import { Link } from '@inertiajs/react';
import { DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Task } from '@/types/office';

export default function MyTasks({ tasks }: { tasks: Task[] }) {
    return (
        <>
            <PageHeader
                title={t('My tasks')}
                subtitle={t('Open tasks, and those you finished this week')}
                icon="ListChecks"
            />
            <DataTable
                rows={tasks}
                empty={t('You have no open tasks.')}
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
