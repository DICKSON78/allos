import { Link, router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { MonthNav } from '@/components/office/month';
import { ProjectNav, hours } from '@/components/office/project/parts';
import { TimeDialog } from '@/components/office/project/time-dialog';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Pagination,
    Panel,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Sum = { id: number; name: string; minutes: number };
type Log = {
    id: number;
    minutes: number;
    worked_on: string;
    note: string | null;
    user: Person;
    task: {
        id: number;
        number: number;
        title: string;
        project: { id: number; key: string; name: string };
    };
};

export default function Time({
    month,
    filter,
    logs,
    people,
    projects,
    myTasks,
}: {
    month: string;
    filter: { user?: string; project?: string };
    logs: Paginated<Log>;
    people: Sum[];
    projects: Sum[];
    myTasks: Option[];
}) {
    const query = (change: Record<string, string>) =>
        Object.fromEntries(
            Object.entries({ month, ...filter, ...change }).filter(
                ([, v]) => v,
            ),
        ) as Record<string, string>;
    const go = (change: Record<string, string>) =>
        router.get('/office/project-time', query(change), {
            preserveScroll: true,
            preserveState: true,
        });
    const bars = (rows: Sum[], key: 'user' | 'project') => (
        <ul className="space-y-3">
            {rows.length === 0 && (
                <li className="text-(--o-muted)">{t('No time logged.')}</li>
            )}
            {rows.map((r) => {
                const on = String(filter[key] ?? '') === String(r.id);

                return (
                    <li key={r.id}>
                        <button
                            type="button"
                            className="block w-full text-left"
                            aria-pressed={on}
                            title={t(on ? 'Show all' : 'Show only this')}
                            onClick={() => go({ [key]: on ? '' : String(r.id) })}
                        >
                            <span className="mb-1 flex justify-between gap-3">
                                <span
                                    className={
                                        on ? 'font-semibold' : undefined
                                    }
                                >
                                    {r.name}
                                </span>
                                <span className="tabular-nums">
                                    {hours(r.minutes)}
                                </span>
                            </span>
                            <span className="block h-2 rounded-full bg-(--o-tint)">
                                <span
                                    className="block h-full rounded-full bg-(--o-primary)"
                                    style={{
                                        width: `${(r.minutes / rows[0].minutes) * 100}%`,
                                    }}
                                />
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );

    return (
        <>
            <PageHeader
                title={t('Time on projects')}
                subtitle={t(
                    'Your own hours, and those of the projects you lead',
                )}
                icon="Timer"
            >
                <a
                    href={`/office/project-time/export?${new URLSearchParams(query({}))}`}
                    className="btn-outline"
                >
                    <Icon name="DownloadSimple" size={16} />
                    CSV
                </a>
                {myTasks.length > 0 && <TimeDialog tasks={myTasks} />}
            </PageHeader>
            <ProjectNav />
            <div className="mb-4">
                <MonthNav month={month} onChange={(m) => go({ month: m })} />
            </div>
            <div className="mb-5 grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('By project')} icon="Kanban">
                    {bars(projects, 'project')}
                </Panel>
                <Panel title={t('By person')} icon="UsersThree">
                    {bars(people, 'user')}
                </Panel>
            </div>
            <DataTable
                rows={logs.data}
                icon="Timer"
                empty={t('No time logged in this month.')}
                columns={[
                    { label: 'Date', cell: (l) => formatDate(l.worked_on) },
                    {
                        label: 'Task',
                        cell: (l) => (
                            <>
                                <Link
                                    href={`/office/tasks/${l.task.id}`}
                                    className="font-medium hover:text-(--o-primary)"
                                >
                                    {l.task.title}
                                </Link>
                                <p className="text-xs text-(--o-muted)">
                                    {l.task.project.key}-{l.task.number} ·{' '}
                                    {l.task.project.name}
                                </p>
                            </>
                        ),
                    },
                    { label: 'Employee', cell: (l) => l.user.name },
                    { label: 'Note', cell: (l) => l.note ?? '–' },
                    { label: 'Hours', cell: (l) => hours(l.minutes) },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (l) => (
                            <span className="inline-flex gap-1.5">
                                <TimeDialog task={l.task.id} log={l} />
                                <ActionButton
                                    href={`/office/tasks/${l.task.id}/time/${l.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this time entry?')}
                                />
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={logs} />
        </>
    );
}
