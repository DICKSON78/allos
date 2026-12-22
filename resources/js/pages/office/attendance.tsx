import { router } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { MonthNav } from '@/components/office/month';
import { ActionButton, DataTable, PageHeader } from '@/components/office/ui';
import { formatDate, formatTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Row = {
    id: number;
    date: string;
    checked_in_at: string;
    checked_out_at: string | null;
    user: Person;
};

export default function Attendance({
    month,
    today,
    records,
    users,
}: {
    month: string;
    today: Row | null;
    records: Row[];
    /** Filled only for people who may correct attendance. */
    users: Option[];
}) {
    const hours = (r: Row) =>
        r.checked_out_at
            ? (
                  (new Date(r.checked_out_at).getTime() -
                      new Date(r.checked_in_at).getTime()) /
                  3600000
              ).toFixed(1)
            : '–';

    const fields: FieldDef[] = [
        {
            name: 'user_id',
            label: 'Employee',
            type: 'select',
            options: users,
        },
        {
            name: 'date',
            label: 'Date',
            type: 'date',
            required: true,
            max: isoDate(),
        },
        { name: 'in', label: 'In', type: 'time', required: true, half: true },
        { name: 'out', label: 'Out', type: 'time', half: true },
    ];

    return (
        <>
            <PageHeader
                title={t('Attendance')}
                subtitle={
                    today
                        ? t('Checked in at :time', {
                              time: formatTime(today.checked_in_at),
                          })
                        : t('You have not checked in today')
                }
                icon="ClockUser"
            >
                {!today && (
                    <ActionButton
                        href="/office/attendance/in"
                        icon="SignIn"
                        variant="primary"
                    >
                        {t('Check in')}
                    </ActionButton>
                )}
                {today && !today.checked_out_at && (
                    <ActionButton href="/office/attendance/out" icon="SignOut">
                        {t('Check out')}
                    </ActionButton>
                )}
                {users.length > 0 && (
                    <FormDialog
                        trigger={t('Add a day')}
                        icon="Plus"
                        small
                        variant="outline"
                        title={t('Add attendance')}
                        subtitle={t(
                            'If the person already has a record on this day, it is replaced.',
                        )}
                        fields={fields}
                        initial={{ date: isoDate() }}
                        action="/office/attendance"
                    />
                )}
            </PageHeader>
            <div className="mb-4">
                <MonthNav
                    month={month}
                    onChange={(m) => router.get('/office/attendance', { month: m })}
                />
            </div>
            <DataTable
                rows={records}
                empty={t('No attendance in this month.')}
                icon="ClockUser"
                columns={[
                    { label: 'Date', cell: (r) => formatDate(r.date) },
                    { label: 'Employee', cell: (r) => r.user.name },
                    { label: 'In', cell: (r) => formatTime(r.checked_in_at) },
                    { label: 'Out', cell: (r) => formatTime(r.checked_out_at) },
                    { label: 'Hours', cell: hours },
                    ...(users.length > 0
                        ? [
                              {
                                  label: 'Actions',
                                  className: 'text-right',
                                  cell: (r: Row) => (
                                      <span className="inline-flex gap-1.5">
                                          <FormDialog
                                              icon="PencilSimple"
                                              small
                                              variant="outline"
                                              triggerTitle={t('Edit')}
                                              title={`${r.user.name}, ${formatDate(r.date)}`}
                                              fields={fields.slice(2)}
                                              extra={{
                                                  user_id: r.user.id,
                                                  date: r.date,
                                              }}
                                              initial={{
                                                  in: formatTime(
                                                      r.checked_in_at,
                                                  ),
                                                  out: r.checked_out_at
                                                      ? formatTime(
                                                            r.checked_out_at,
                                                        )
                                                      : '',
                                              }}
                                              action="/office/attendance"
                                          />
                                          <ActionButton
                                              href={`/office/attendance/${r.id}`}
                                              method="delete"
                                              icon="Trash"
                                              title={t('Delete')}
                                              confirm={t(
                                                  'Remove this attendance record?',
                                              )}
                                          />
                                      </span>
                                  ),
                              },
                          ]
                        : []),
                ]}
            />
        </>
    );
}
