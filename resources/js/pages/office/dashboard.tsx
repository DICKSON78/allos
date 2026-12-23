import { Link, usePage } from '@inertiajs/react';
import { DonutChart } from '@/components/donut';
import type { IconName } from '@/components/icon';
import { CheckInOut } from '@/components/office/attendance';
import {
    Empty,
    PageHeader,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatDateTime, formatTime, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Meeting, Person, Task } from '@/types/office';

type Props = {
    attendance: {
        checked_in_at: string;
        checked_out_at: string | null;
    } | null;
    signature: boolean;
    open: { projects: boolean; meetings: boolean; attendance: boolean };
    tasks: Task[];
    meetings: Meeting[];
    announcements: {
        id: number;
        title: string;
        body: string;
        user: Person;
        created_at: string;
    }[];
    taskStatus: Record<string, number>;
    team: { present: number; leave: number; absent: number } | null;
    stats: Record<string, number>;
};

/** Work gets darker as it moves towards done. */
const stages = {
    todo: '#d3e0ee',
    in_progress: '#8fd0f2',
    review: '#109fe3',
    done: '#2c3892',
};

const tiles: Record<string, [IconName, string]> = {
    'Active projects': ['Kanban', '/office/projects'],
    'Open tasks': ['ListChecks', '/office/my-tasks'],
    'Overdue tasks': ['Warning', '/office/my-tasks'],
    'Leave to approve': ['CalendarCheck', '/office/leave'],
    'Spending to approve': ['Receipt', '/office/expenses'],
    'New leads': ['Funnel', '/office/leads'],
    'Overdue invoices': ['Invoice', '/office/invoices'],
    'Bills to approve': ['Receipt', '/office/bills?status=pending'],
    'New applications': ['Tray', '/office/candidates?status=received'],
    'Offers to approve': ['FileText', '/office/offers?status=pending'],
    'Scorecards to fill in': ['ClipboardText', '/office/interviews'],
    'Candidates to assess': ['ClipboardText', '/office/assessments'],
    'Visitors in office': ['IdentificationCard', '/office/reception'],
    'Meetings to answer': ['CalendarBlank', '/office/meetings'],
    'Action points': ['ListChecks', '/office/meetings'],
    'My visitors here': ['IdentificationCard', '/office/visitors'],
    'Messages for me': ['PhoneCall', '/office/visitors?view=messages'],
    'Parcels to collect': ['Package', '/office/visitors?view=parcels'],
};

export default function Dashboard({
    attendance,
    signature,
    open,
    tasks,
    meetings,
    announcements,
    taskStatus,
    team,
    stats,
}: Props) {
    const { user } = usePage().props.auth;
    const taskParts = Object.entries(stages).map(([status, color]) => ({
        name: label(status),
        value: taskStatus[status] ?? 0,
        color,
    }));
    const taskTotal = taskParts.reduce((sum, p) => sum + p.value, 0);

    return (
        <>
            <PageHeader
                title={t('Welcome, :name', { name: user.name.split(' ')[0] })}
                subtitle={
                    !open.attendance
                        ? undefined
                        : attendance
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
                {open.attendance && <CheckInOut today={attendance} signature={signature} />}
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
                {open.projects && <div className="grid gap-5">
                    <Panel title={t('Project tasks by status')} icon="Kanban">
                        {taskTotal === 0 ? (
                            <Empty message={t('No tasks in your projects yet.')} />
                        ) : (
                            <DonutChart
                                label={t('Project tasks by status')}
                                parts={taskParts}
                                total={taskTotal}
                                unit={t('tasks')}
                            />
                        )}
                    </Panel>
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
                </div>}
                <div className="grid gap-5">
                    {team && (
                        <Panel title={t('Team today')} icon="Users">
                            <DonutChart
                                label={t('Team today')}
                                parts={[
                                    {
                                        name: t('Checked in'),
                                        value: team.present,
                                        color: '#2c3892',
                                    },
                                    {
                                        name: t('On leave'),
                                        value: team.leave,
                                        color: '#109fe3',
                                    },
                                    {
                                        name: t('Not checked in'),
                                        value: team.absent,
                                        color: '#d3e0ee',
                                    },
                                ]}
                                total={team.present + team.leave + team.absent}
                                unit={t('people')}
                            />
                        </Panel>
                    )}
                    {open.meetings && <Panel title={t('Meetings this week')} icon="CalendarBlank">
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
                    </Panel>}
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
