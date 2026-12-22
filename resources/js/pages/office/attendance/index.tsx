import { Link, router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import {
    AttendanceNav,
    CheckInOut,
    signatureField,
} from '@/components/office/attendance';
import type {
    AttendanceRecord,
    Day,
    Totals,
} from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { MonthNav } from '@/components/office/month';
import { PageHeader, StatTile, Status } from '@/components/office/ui';
import { formatMinutes, formatMonth, formatTime, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Props = {
    month: string;
    today: AttendanceRecord | null;
    signature: boolean;
    shift: {
        name: string;
        starts_at: string;
        ends_at: string;
        grace_minutes: number;
    } | null;
    overview: { days: Day[]; totals: Totals };
    timesheet: { id: number; status: string; comment: string | null } | null;
    canSign: boolean;
    /** Days with overtime that is waiting or approved. */
    claimed: string[];
};

export const correctionFields = (): FieldDef[] => [
    {
        name: 'date',
        label: 'Date',
        type: 'date',
        required: true,
        max: isoDate(),
    },
    { name: 'in', label: 'In', type: 'time', required: true, half: true },
    { name: 'out', label: 'Out', type: 'time', half: true },
    {
        name: 'reason',
        label: 'Reason',
        required: true,
        placeholder: t('I forgot to check out'),
    },
];

export default function Attendance({
    month,
    today,
    signature,
    shift,
    overview,
    timesheet,
    canSign,
    claimed,
}: Props) {
    const { totals, days } = overview;
    const closed =
        !!timesheet && ['submitted', 'approved'].includes(timesheet.status);

    return (
        <>
            <PageHeader
                title={t('Attendance')}
                subtitle={
                    today
                        ? today.checked_out_at
                            ? t('In at :in, out at :out', {
                                  in: formatTime(today.checked_in_at),
                                  out: formatTime(today.checked_out_at),
                              })
                            : t('Checked in at :time', {
                                  time: formatTime(today.checked_in_at),
                              })
                        : t('You have not checked in today')
                }
                icon="ClockUser"
            >
                <CheckInOut today={today} signature={signature} />
            </PageHeader>
            <AttendanceNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    name={t('Days present')}
                    value={totals.present}
                    icon="CheckCircle"
                />
                <StatTile
                    name={t('Hours worked')}
                    value={formatMinutes(totals.worked)}
                    icon="Clock"
                />
                <StatTile
                    name={t('Days late')}
                    value={totals.late_days}
                    icon="Hourglass"
                />
                <StatTile
                    name={t('Absent without leave')}
                    value={totals.absent}
                    icon="WarningCircle"
                />
            </div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <MonthNav
                    month={month}
                    onChange={(m) =>
                        router.get('/office/attendance', { month: m })
                    }
                />
                <div className="flex flex-wrap items-center gap-2">
                    {shift && (
                        <span className="text-(--o-muted)">
                            {shift.name}: {shift.starts_at.slice(0, 5)} –{' '}
                            {shift.ends_at.slice(0, 5)}
                        </span>
                    )}
                    {timesheet && (
                        <Link
                            href={`/office/timesheets/${timesheet.id}`}
                            className="btn-outline"
                        >
                            <Icon name="FileText" size={16} />
                            {t('Timesheet')} <Status value={timesheet.status} />
                        </Link>
                    )}
                    {!closed && (
                        <FormDialog
                            trigger={t('Ask for a correction')}
                            icon="PencilSimple"
                            variant="outline"
                            title={t('Ask for a correction')}
                            fields={correctionFields()}
                            action="/office/attendance/corrections"
                            submit="Send request"
                        />
                    )}
                    {!closed && canSign && (
                        <FormDialog
                            trigger={t('Sign this month')}
                            icon="PencilSimple"
                            title={t('Timesheet for :month', {
                                month: formatMonth(month),
                            })}
                            subtitle={t(
                                'I confirm these days and hours are right: :days days present, :hours hours worked, :absent days absent.',
                                {
                                    days: totals.present,
                                    hours: formatMinutes(totals.worked),
                                    absent: totals.absent,
                                },
                            )}
                            fields={[signatureField]}
                            extra={{ month }}
                            action="/office/timesheets"
                            submit="Sign and send"
                        />
                    )}
                </div>
            </div>
            {timesheet?.status === 'returned' && (
                <p className="mb-4 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    {t('Your timesheet came back: :comment', {
                        comment: timesheet.comment ?? '',
                    })}
                </p>
            )}
            <DayTable
                days={days}
                action={(d) =>
                    d.extra >= 30 &&
                    d.out &&
                    !claimed.includes(d.date) && (
                        <FormDialog
                            trigger={t('Claim overtime')}
                            icon="Timer"
                            small
                            variant="outline"
                            title={t('Claim overtime')}
                            fields={[
                                {
                                    name: 'hours',
                                    label: 'Hours',
                                    type: 'number',
                                    step: '0.25',
                                    min: '0.25',
                                    max: '24',
                                    required: true,
                                    half: true,
                                },
                                {
                                    name: 'kind',
                                    label: 'When',
                                    type: 'select',
                                    half: true,
                                    options: [
                                        'normal',
                                        'rest_day',
                                        'night',
                                    ].map((k) => ({ id: k, name: label(k) })),
                                },
                                {
                                    name: 'reason',
                                    label: 'What was done',
                                    required: true,
                                },
                            ]}
                            initial={{
                                hours: Math.floor(d.extra / 15) / 4,
                                kind: 'normal',
                            }}
                            extra={{ worked_on: d.date }}
                            action="/office/overtime"
                            submit="Send for approval"
                        />
                    )
                }
            />
        </>
    );
}

export function DayTable({
    days,
    action,
}: {
    days: Day[];
    action?: (day: Day) => React.ReactNode;
}) {
    return (
        <div className="re-table-wrap">
            <div className="overflow-x-auto">
                <table className="re-table">
                    <thead>
                        <tr>
                            {[
                                'Day',
                                'Status',
                                'In',
                                'Out',
                                'Worked',
                                'Late',
                                'Extra',
                                ...(action ? [''] : []),
                            ].map((h) => (
                                <th key={h}>{h && t(h)}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {days.map((d) => {
                            const quiet = ['day_off', 'none'].includes(
                                d.status,
                            );

                            return (
                                <tr
                                    key={d.date}
                                    className={
                                        quiet ? 'text-(--o-muted)' : undefined
                                    }
                                >
                                    <td className="whitespace-nowrap">
                                        {new Date(
                                            `${d.date}T00:00`,
                                        ).toLocaleDateString('en-GB', {
                                            weekday: 'short',
                                            day: 'numeric',
                                            month: 'short',
                                        })}
                                    </td>
                                    <td>
                                        {quiet ? (
                                            d.status === 'day_off' &&
                                            t('Day off')
                                        ) : (
                                            <Status value={d.status} />
                                        )}
                                        {(d.text ||
                                            d.edited ||
                                            (d.place &&
                                                d.place !== 'office')) && (
                                            <p className="mt-1 text-xs text-(--o-muted)">
                                                {[
                                                    d.place &&
                                                        d.place !== 'office' &&
                                                        label(d.place),
                                                    d.text,
                                                    d.edited && t('corrected'),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        )}
                                    </td>
                                    <td>{d.in ?? '–'}</td>
                                    <td>{d.out ?? '–'}</td>
                                    <td>
                                        {d.worked
                                            ? formatMinutes(d.worked)
                                            : '–'}
                                    </td>
                                    <td>
                                        {d.late ? formatMinutes(d.late) : '–'}
                                    </td>
                                    <td>
                                        {d.extra ? formatMinutes(d.extra) : '–'}
                                    </td>
                                    {action && (
                                        <td className="text-right">
                                            {action(d)}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
