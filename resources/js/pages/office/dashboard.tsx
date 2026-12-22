import { Link, usePage } from '@inertiajs/react';
import type { IconName } from '@/components/icon';
import {
    ActionButton,
    Empty,
    PageHeader,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatDateTime, formatTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Meeting, Person, Task } from '@/types/office';

type Props = {
    attendance: {
        checked_in_at: string;
        checked_out_at: string | null;
    } | null;
    tasks: Task[];
    meetings: Meeting[];
    announcements: {
        id: number;
        title: string;
        body: string;
        user: Person;
        created_at: string;
    }[];
    stats: Record<string, number>;
};

const tiles: Record<string, [IconName, string]> = {
    'Active projects': ['Kanban', '/office/projects'],
    'Open tasks': ['ListChecks', '/office/my-tasks'],
    'Overdue tasks': ['Warning', '/office/my-tasks'],
    'Leave to approve': ['CalendarCheck', '/office/leave'],
    'Spending to approve': ['Receipt', '/office/expenses'],
    'New leads': ['Funnel', '/office/leads'],
    'Overdue invoices': ['Invoice', '/office/invoices'],
    'Visitors in office': ['IdentificationCard', '/office/visitors'],
};

export default function Dashboard({
    attendance,
    tasks,
    meetings,
    announcements,
    stats,
}: Props) {
    const { user } = usePage().props.auth;

    return (
        <>
            <PageHeader
                title={t('Welcome, :name', { name: user.name.split(' ')[0] })}
                subtitle={
                    attendance
                        ? attendance.checked_out_at
                            ? t('You worked from :in to :out today', {
                                  in: formatTime(attendance.checked_in_at),
                                  out: formatTime(attendance.checked_out_at),
                              })
                            : t('Checked in at :time', {
                                  time: formatTime(attendance.checked_in_at),
                              })
                        : t('You have not checked in today')
                }
                icon="SquaresFour"
            >
                {!attendance && (
                    <ActionButton
                        href="/office/attendance/in"
                        icon="SignIn"
                        variant="primary"
                    >
                        {t('Check in')}
                    </ActionButton>
                )}
                {attendance && !attendance.checked_out_at && (
                    <ActionButton href="/office/attendance/out" icon="SignOut">
                        {t('Check out')}
                    </ActionButton>
                )}
            </PageHeader>

            <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                {Object.entries(stats).map(([name, value]) => (
                    <StatTile
                        key={name}
                        name={t(name)}
                        value={value}
                        icon={tiles[name][0]}
                        href={tiles[name][1]}
                    />
                ))}
            </div>

            <div className="mt-5 grid items-start gap-5 xl:grid-cols-2">
                <Panel
                    title={t('My next tasks')}
                    icon="ListChecks"
                    actions={
                        <Link
                            href="/office/my-tasks"
                            className="text-xs font-semibold text-(--o-primary-dark)"
                        >
                            {t('View all')}
                        </Link>
                    }
                >
                    {tasks.length === 0 && (
                        <Empty message={t('You have no open tasks.')} />
                    )}
                    <ul className="divide-y divide-(--o-border)">
                        {tasks.map((task) => (
                            <li key={task.id}>
                                <Link
                                    href={`/office/tasks/${task.id}`}
                                    className="flex items-center gap-3 py-3 hover:text-(--o-primary)"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">
                                            {task.title}
                                        </span>
                                        <span
                                            className={
                                                task.due_on &&
                                                task.due_on < isoDate()
                                                    ? 'text-xs text-(--o-danger)'
                                                    : 'text-xs text-(--o-muted)'
                                            }
                                        >
                                            {task.project?.name}
                                            {task.due_on &&
                                                ` · ${formatDate(task.due_on)}`}
                                        </span>
                                    </span>
                                    <Status value={task.status} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <div className="grid gap-5">
                    <Panel title={t('Meetings this week')} icon="CalendarBlank">
                        {meetings.length === 0 && (
                            <Empty
                                message={t('No meetings in the next 7 days.')}
                            />
                        )}
                        <ul className="divide-y divide-(--o-border)">
                            {meetings.map((m) => (
                                <li key={m.id}>
                                    <Link
                                        href={`/office/meetings/${m.id}`}
                                        className="block py-3 hover:text-(--o-primary)"
                                    >
                                        <span className="block font-medium">
                                            {m.title}
                                        </span>
                                        <span className="text-xs text-(--o-muted)">
                                            {formatDateTime(m.starts_at)}
                                            {m.room && ` · ${m.room.name}`}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title={t('Announcements')} icon="Megaphone">
                        {announcements.length === 0 && (
                            <Empty message={t('No announcements.')} />
                        )}
                        <ul className="space-y-4">
                            {announcements.map((a) => (
                                <li key={a.id}>
                                    <p className="font-medium">{a.title}</p>
                                    <p className="line-clamp-3 whitespace-pre-line text-(--o-muted)">
                                        {a.body}
                                    </p>
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {a.user.name} ·{' '}
                                        {formatDate(a.created_at)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>
        </>
    );
}
