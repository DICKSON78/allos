import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AttendanceNav } from '@/components/office/attendance';
import type { Day } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import {
    ActionButton,
    DataTable,
    Modal,
    PageHeader,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMinutes, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Row = {
    id: number;
    name: string;
    job_title: string | null;
    department: string | null;
    shift: string | null;
    day: Day;
    record_id: number | null;
    signatures: SignatureData[];
    editor: string | null;
};

export default function Team({ date, people }: { date: string; people: Row[] }) {
    const edit = usePage().props.auth.can.includes('people.manage');
    const count = (...s: string[]) =>
        people.filter((p) => s.includes(p.day.status)).length;

    return (
        <>
            <PageHeader
                title={t('Everyone, by day')}
                subtitle={formatDate(date)}
                icon="UsersThree"
            >
                <input
                    type="date"
                    className="form-input w-auto"
                    aria-label={t('Date')}
                    max={isoDate()}
                    value={date}
                    onChange={(e) =>
                        e.target.value &&
                        router.get('/office/attendance/team', {
                            date: e.target.value,
                        })
                    }
                />
            </PageHeader>
            <AttendanceNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    name={t('Came in')}
                    value={count('present', 'late', 'working', 'no_check_out')}
                    icon="CheckCircle"
                />
                <StatTile
                    name={t('Late')}
                    value={people.filter((p) => p.day.late > 0).length}
                    icon="Hourglass"
                />
                <StatTile
                    name={t('On leave')}
                    value={count('leave')}
                    icon="CalendarCheck"
                />
                <StatTile
                    name={t('Not in')}
                    value={count('absent', 'expected')}
                    icon="WarningCircle"
                />
            </div>
            <DataTable
                rows={people}
                icon="UsersThree"
                empty={t('Nobody here.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (p) => (
                            <>
                                <span className="font-medium">{p.name}</span>
                                <p className="text-xs text-(--o-muted)">
                                    {[p.department, p.shift]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (p) => (
                            <>
                                <Status
                                    value={
                                        p.day.status === 'expected'
                                            ? 'not_in_yet'
                                            : p.day.status
                                    }
                                />
                                {(p.day.text || p.editor) && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {[
                                            p.day.text,
                                            p.editor &&
                                                t('corrected by :name', {
                                                    name: p.editor,
                                                }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'In',
                        cell: (p) => (
                            <>
                                {p.day.in ?? '–'}
                                {p.day.late > 0 && (
                                    <p className="text-xs text-amber-700">
                                        +{formatMinutes(p.day.late)}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    { label: 'Out', cell: (p) => p.day.out ?? '–' },
                    {
                        label: 'Worked',
                        cell: (p) =>
                            p.day.worked ? formatMinutes(p.day.worked) : '–',
                    },
                    {
                        label: 'Place',
                        cell: (p) => (p.day.place ? label(p.day.place) : '–'),
                    },
                    {
                        label: 'Signed',
                        cell: (p) =>
                            p.signatures.length ? (
                                <Signatures row={p} />
                            ) : (
                                '–'
                            ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) =>
                            edit && (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog
                                        icon={
                                            p.record_id
                                                ? 'PencilSimple'
                                                : 'Plus'
                                        }
                                        small
                                        variant="outline"
                                        triggerTitle={t('Correct this day')}
                                        title={`${p.name}, ${formatDate(date)}`}
                                        fields={[
                                            {
                                                name: 'in',
                                                label: 'In',
                                                type: 'time',
                                                required: true,
                                                half: true,
                                            },
                                            {
                                                name: 'out',
                                                label: 'Out',
                                                type: 'time',
                                                half: true,
                                            },
                                            { name: 'note', label: 'Note' },
                                        ]}
                                        initial={{
                                            in: p.day.in,
                                            out: p.day.out,
                                            note: p.record_id
                                                ? p.day.text
                                                : null,
                                        }}
                                        extra={{ user_id: p.id, date }}
                                        action="/office/attendance"
                                    />
                                    {p.record_id && (
                                        <ActionButton
                                            href={`/office/attendance/${p.record_id}`}
                                            method="delete"
                                            icon="Trash"
                                            title={t('Remove')}
                                            confirm={t(
                                                'Remove the attendance of this day?',
                                            )}
                                        />
                                    )}
                                </span>
                            ),
                    },
                ]}
            />
        </>
    );
}

function Signatures({ row }: { row: Row }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                className="btn-outline btn-xs"
                onClick={() => setOpen(true)}
            >
                {t('View')}
            </button>
            <Modal open={open} onClose={() => setOpen(false)} title={row.name}>
                <div className="grid gap-5 sm:grid-cols-2">
                    {row.signatures.map((s) => (
                        <SignatureView
                            key={s.id}
                            signature={s}
                            title={label(s.purpose)}
                        />
                    ))}
                </div>
            </Modal>
        </>
    );
}
