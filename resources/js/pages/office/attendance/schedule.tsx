import { router } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { AttendanceNav } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Panel,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';

type Shift = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    break_minutes: number;
    grace_minutes: number;
    days: number[];
    is_default: boolean;
};

const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const shiftFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, placeholder: 'Night shift' },
    {
        name: 'starts_at',
        label: 'Starts',
        type: 'time',
        required: true,
        half: true,
    },
    {
        name: 'ends_at',
        label: 'Ends',
        type: 'time',
        required: true,
        half: true,
        hint: 'Earlier than the start means the next day.',
    },
    {
        name: 'break_minutes',
        label: 'Break in minutes',
        type: 'number',
        min: '0',
        required: true,
        half: true,
    },
    {
        name: 'grace_minutes',
        label: 'Allowed delay in minutes',
        type: 'number',
        min: '0',
        required: true,
        half: true,
    },
    {
        name: 'days',
        label: 'Working days',
        type: 'people',
        options: dayNames.map((d, i) => ({ id: i + 1, name: t(d) })),
    },
    {
        name: 'is_default',
        label: 'Usual shift, for everyone without another one',
        type: 'checkbox',
    },
];

const holidayFields: FieldDef[] = [
    { name: 'date', label: 'Date', type: 'date', required: true, half: true },
    { name: 'name', label: 'Name', required: true, half: true },
];

export default function Schedule({
    year,
    shifts,
    holidays,
    people,
    signature,
}: {
    year: number;
    shifts: Shift[];
    holidays: { id: number; date: string; name: string }[];
    people: { id: number; name: string; shift_id: number | null }[];
    signature: boolean;
}) {
    return (
        <>
            <PageHeader
                title={t('Shifts and holidays')}
                subtitle={t('The timetable that attendance is compared with')}
                icon="CalendarBlank"
            >
                <FormDialog
                    trigger={t('Add shift')}
                    icon="Plus"
                    title={t('Add shift')}
                    fields={shiftFields}
                    initial={{
                        starts_at: '08:00',
                        ends_at: '17:00',
                        break_minutes: 60,
                        grace_minutes: 10,
                        days: [1, 2, 3, 4, 5],
                    }}
                    action="/office/schedule/shifts"
                />
            </PageHeader>
            <AttendanceNav />
            <div className="mb-5 grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                {shifts.map((s) => {
                    const members = people.filter((p) => p.shift_id === s.id);

                    return (
                        <Panel
                            key={s.id}
                            title={s.name}
                            icon="Clock"
                            actions={
                                <span className="flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit shift')}
                                        fields={shiftFields}
                                        initial={{
                                            ...s,
                                            starts_at: s.starts_at.slice(0, 5),
                                            ends_at: s.ends_at.slice(0, 5),
                                        }}
                                        action={`/office/schedule/shifts/${s.id}`}
                                        method="put"
                                    />
                                    {!s.is_default && (
                                        <ActionButton
                                            href={`/office/schedule/shifts/${s.id}`}
                                            method="delete"
                                            icon="Trash"
                                            title={t('Remove')}
                                            confirm={t(
                                                'Remove this shift? Its people follow the usual shift from now on.',
                                            )}
                                        />
                                    )}
                                </span>
                            }
                        >
                            <p className="text-2xl font-semibold tabular-nums">
                                {s.starts_at.slice(0, 5)} –{' '}
                                {s.ends_at.slice(0, 5)}
                            </p>
                            <p className="mt-1 text-(--o-muted)">
                                {s.days.map((d) => t(dayNames[d - 1])).join(', ')}
                            </p>
                            <p className="mt-1 text-xs text-(--o-muted)">
                                {t(
                                    'Break :break min, allowed delay :grace min',
                                    {
                                        break: s.break_minutes,
                                        grace: s.grace_minutes,
                                    },
                                )}
                            </p>
                            <div className="mt-4 flex items-center justify-between gap-3 border-t border-(--o-border) pt-3">
                                <span className="text-xs text-(--o-muted)">
                                    {s.is_default
                                        ? t('Everyone without another shift')
                                        : members
                                              .map((m) => m.name)
                                              .join(', ') || t('Nobody yet')}
                                </span>
                                {!s.is_default && (
                                    <FormDialog
                                        trigger={t('People')}
                                        icon="Users"
                                        small
                                        variant="outline"
                                        title={t('People on :shift', {
                                            shift: s.name,
                                        })}
                                        fields={[
                                            {
                                                name: 'user_ids',
                                                label: 'Employees',
                                                type: 'people',
                                                options: people,
                                            },
                                        ]}
                                        initial={{
                                            user_ids: members.map((m) => m.id),
                                        }}
                                        action={`/office/schedule/shifts/${s.id}/people`}
                                        method="put"
                                    />
                                )}
                            </div>
                        </Panel>
                    );
                })}
                <Panel title={t('Signing')} icon="PencilSimple">
                    <p className="text-(--o-muted)">
                        {t(
                            signature
                                ? 'Everyone signs when they check in and check out.'
                                : 'Check-in and check-out work without a signature. Timesheets are always signed.',
                        )}
                    </p>
                    <div className="mt-4">
                        <ActionButton
                            href="/office/schedule/signature"
                            method="put"
                            data={{ required: !signature }}
                        >
                            {t(signature ? 'Switch off' : 'Switch on')}
                        </ActionButton>
                    </div>
                </Panel>
            </div>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        className="page-btn"
                        aria-label={t('Previous year')}
                        onClick={() =>
                            router.get('/office/schedule', { year: year - 1 })
                        }
                    >
                        <Icon name="CaretLeft" />
                    </button>
                    <h2 className="px-1 text-base font-semibold">
                        {t('Public holidays :year', { year })}
                    </h2>
                    <button
                        type="button"
                        className="page-btn"
                        aria-label={t('Next year')}
                        onClick={() =>
                            router.get('/office/schedule', { year: year + 1 })
                        }
                    >
                        <Icon name="CaretRight" />
                    </button>
                </div>
                <div className="flex gap-2">
                    <ActionButton
                        href="/office/schedule/holidays/usual"
                        data={{ year }}
                        icon="CalendarCheck"
                    >
                        {t('Add the usual Tanzanian holidays')}
                    </ActionButton>
                    <FormDialog
                        trigger={t('Add holiday')}
                        icon="Plus"
                        small
                        title={t('Add holiday')}
                        fields={holidayFields}
                        
                        action="/office/schedule/holidays"
                    />
                </div>
            </div>
            <DataTable
                rows={holidays}
                icon="CalendarBlank"
                empty={t('No holidays for this year yet.')}
                columns={[
                    {
                        label: 'Date',
                        cell: (h) =>
                            `${new Date(`${h.date}T00:00`).toLocaleDateString('en-GB', { weekday: 'long' })}, ${formatDate(h.date)}`,
                    },
                    {
                        label: 'Name',
                        cell: (h) => (
                            <span className="font-medium">{h.name}</span>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (h) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit holiday')}
                                    fields={holidayFields}
                                    initial={{ date: h.date, name: h.name }}
                                    action={`/office/schedule/holidays/${h.id}`}
                                    method="put"
                                />
                                <ActionButton
                                    href={`/office/schedule/holidays/${h.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this holiday?')}
                                />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
