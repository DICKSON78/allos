import { Link } from '@inertiajs/react';
import { ProjectNav, hours } from '@/components/office/project/parts';
import { Avatar, PageHeader, Status } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Row = {
    id: number;
    name: string;
    job_title: string | null;
    capacity: number;
    planned: number;
    logged: number;
    late: number;
    unestimated: number;
    tasks: {
        id: number;
        code: string;
        title: string;
        status: string;
        priority: string;
        due_on: string | null;
        left: number;
    }[];
};

export default function Workload({
    people,
    until,
}: {
    people: Row[];
    until: string;
}) {
    return (
        <>
            <PageHeader
                title={t('Workload')}
                subtitle={t(
                    'Work that is due until :date against working hours, without holidays and leave',
                    { date: formatDate(until) },
                )}
                icon="UsersThree"
            />
            <ProjectNav />
            <div className="grid gap-3">
                {people.map((p) => {
                    const share = p.capacity
                        ? p.planned / p.capacity
                        : p.planned
                          ? 2
                          : 0;

                    return (
                        <details key={p.id} className="card py-4!">
                            <summary className="grid cursor-pointer list-none items-center gap-x-5 gap-y-2 md:grid-cols-[240px_1fr_auto]">
                                <span className="flex min-w-0 items-center gap-3">
                                    <Avatar name={p.name} />
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">
                                            {p.name}
                                        </span>
                                        <span className="block truncate text-xs text-(--o-muted)">
                                            {p.job_title}
                                        </span>
                                    </span>
                                </span>
                                <span>
                                    <span className="mb-1.5 flex justify-between text-xs">
                                        <span>
                                            {t(':planned of :capacity', {
                                                planned: hours(p.planned),
                                                capacity: hours(p.capacity),
                                            })}
                                        </span>
                                        <span
                                            className={cn(
                                                'font-semibold',
                                                share > 1 &&
                                                    'text-(--o-danger)',
                                            )}
                                        >
                                            {share > 1
                                                ? t('Too much')
                                                : `${Math.round(share * 100)}%`}
                                        </span>
                                    </span>
                                    <span className="block h-2 rounded-full bg-(--o-tint)">
                                        <span
                                            className={cn(
                                                'block h-full rounded-full',
                                                share > 1
                                                    ? 'bg-(--o-danger)'
                                                    : 'bg-(--o-primary)',
                                            )}
                                            style={{
                                                width: `${Math.min(1, share) * 100}%`,
                                            }}
                                        />
                                    </span>
                                </span>
                                <span className="flex flex-wrap gap-x-4 text-xs text-(--o-muted) md:w-64 md:justify-end">
                                    <span>
                                        {t('Open: :n', { n: p.tasks.length })}
                                    </span>
                                    {p.late > 0 && (
                                        <span className="text-(--o-danger)">
                                            {t('Late: :n', { n: p.late })}
                                        </span>
                                    )}
                                    {p.unestimated > 0 && (
                                        <span>
                                            {t('No estimate: :n', {
                                                n: p.unestimated,
                                            })}
                                        </span>
                                    )}
                                    <span>
                                        {t('Last 7 days: :h', {
                                            h: hours(p.logged),
                                        })}
                                    </span>
                                </span>
                            </summary>
                            <ul className="mt-4 divide-y divide-(--o-border) border-t border-(--o-border) pt-2">
                                {p.tasks.length === 0 && (
                                    <li className="py-2 text-(--o-muted)">
                                        {t('No open tasks.')}
                                    </li>
                                )}
                                {p.tasks.map((x) => (
                                    <li
                                        key={x.id}
                                        className="flex flex-wrap items-center gap-3 py-2"
                                    >
                                        <Link
                                            href={`/office/tasks/${x.id}`}
                                            className="min-w-40 flex-1 hover:text-(--o-primary)"
                                        >
                                            <span className="mr-2 text-xs text-(--o-muted)">
                                                {x.code}
                                            </span>
                                            {x.title}
                                        </Link>
                                        <span
                                            className={cn(
                                                'text-xs',
                                                x.due_on &&
                                                    x.due_on < isoDate() &&
                                                    'text-(--o-danger)',
                                            )}
                                        >
                                            {formatDate(x.due_on)}
                                        </span>
                                        <span className="text-xs">
                                            {hours(x.left)}
                                        </span>
                                        <Status value={x.status} />
                                    </li>
                                ))}
                            </ul>
                        </details>
                    );
                })}
            </div>
        </>
    );
}
