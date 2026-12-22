import { router } from '@inertiajs/react';
import { MonthNav } from '@/components/office/month';
import { ActionButton, DataTable, PageHeader } from '@/components/office/ui';
import { formatDate, formatTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Person } from '@/types/office';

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
}: {
    month: string;
    today: Row | null;
    records: Row[];
}) {
    const hours = (r: Row) =>
        r.checked_out_at
            ? (
                  (new Date(r.checked_out_at).getTime() -
                      new Date(r.checked_in_at).getTime()) /
                  3600000
              ).toFixed(1)
            : '–';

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
                ]}
            />
        </>
    );
}
