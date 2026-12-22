import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { AttendanceNav } from '@/components/office/attendance';
import type { Totals } from '@/components/office/attendance';
import { MonthNav } from '@/components/office/month';
import { DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatMinutes } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Row = {
    id: number;
    name: string;
    department: string | null;
    totals: Totals;
    days: { date: string; status: string }[];
    timesheet: { id: number; status: string } | null;
};

/** Colour plus the first letter, so the strip also reads without colour. */
const marks: Record<string, [string, string]> = {
    present: ['P', 'bg-[#2c3892] text-white'],
    working: ['P', 'bg-[#2c3892] text-white'],
    late: ['T', 'bg-[#8fd0f2] text-[#0b1444]'],
    no_check_out: ['?', 'bg-amber-200 text-amber-900'],
    absent: ['A', 'bg-red-600 text-white'],
    leave: ['L', 'bg-[#d3e0ee] text-[#17233f]'],
    holiday: ['H', 'bg-[#e9eef6] text-[#475569]'],
};

export default function Report({
    month,
    people,
}: {
    month: string;
    people: Row[];
}) {
    const [query, setQuery] = useState('');

    return (
        <>
            <PageHeader
                title={t('Month report')}
                subtitle={t('Presence, delays and absence of everyone')}
                icon="ChartBar"
            >
                <a
                    href={`/office/attendance/export?month=${month}`}
                    className="btn-outline"
                >
                    <Icon name="DownloadSimple" size={16} />
                    CSV
                </a>
            </PageHeader>
            <AttendanceNav />
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <MonthNav
                    month={month}
                    onChange={(m) =>
                        router.get('/office/attendance/report', { month: m })
                    }
                />
                <input
                    type="search"
                    className="form-input max-w-64"
                    placeholder={t('Search')}
                    aria-label={t('Search employees')}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            <ul className="mb-4 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-(--o-muted)">
                {['present', 'late', 'absent', 'leave', 'holiday', 'no_check_out'].map(
                    (s) => (
                        <li key={s} className="flex items-center gap-1.5">
                            <Mark status={s} />
                            {label(s)}
                        </li>
                    ),
                )}
            </ul>
            <DataTable
                rows={people.filter((p) =>
                    `${p.name} ${p.department ?? ''}`
                        .toLowerCase()
                        .includes(query.toLowerCase()),
                )}
                icon="ChartBar"
                empty={t('Nobody here.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (p) => (
                            <>
                                <span className="font-medium whitespace-nowrap">
                                    {p.name}
                                </span>
                                <p className="text-xs text-(--o-muted)">
                                    {p.department}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Days',
                        cell: (p) => (
                            <span className="flex gap-0.5">
                                {p.days.map((d) => (
                                    <Mark
                                        key={d.date}
                                        status={d.status}
                                        title={`${d.date}: ${label(d.status)}`}
                                    />
                                ))}
                            </span>
                        ),
                    },
                    { label: 'Present', cell: (p) => p.totals.present },
                    { label: 'Late', cell: (p) => p.totals.late_days },
                    { label: 'Absent', cell: (p) => p.totals.absent },
                    {
                        label: 'Hours',
                        cell: (p) => formatMinutes(p.totals.worked),
                    },
                    {
                        label: 'Extra',
                        cell: (p) => formatMinutes(p.totals.extra),
                    },
                    {
                        label: 'Timesheet',
                        cell: (p) =>
                            p.timesheet ? (
                                <Link
                                    href={`/office/timesheets/${p.timesheet.id}`}
                                >
                                    <Status value={p.timesheet.status} />
                                </Link>
                            ) : (
                                '–'
                            ),
                    },
                ]}
            />
        </>
    );
}

function Mark({ status, title }: { status: string; title?: string }) {
    const [letter, css] = marks[status] ?? ['', 'bg-[#f1f5f9]'];

    return (
        <span
            title={title}
            className={`grid h-5 w-4 shrink-0 place-items-center rounded-[4px] text-[10px] font-semibold ${css}`}
        >
            {letter}
        </span>
    );
}
