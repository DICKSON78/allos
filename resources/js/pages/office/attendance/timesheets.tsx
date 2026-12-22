import { Link } from '@inertiajs/react';
import { AttendanceNav } from '@/components/office/attendance';
import type { Totals } from '@/components/office/attendance';
import {
    DataTable,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatMinutes, formatMonth } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Sheet = {
    id: number;
    user: Person;
    month: string;
    status: string;
    totals: Totals;
};

export default function Timesheets({
    timesheets,
}: {
    timesheets: Paginated<Sheet>;
}) {
    return (
        <>
            <PageHeader
                title={t('Timesheets')}
                subtitle={t(
                    'Signed by the employee, then by a manager. A signed month is closed.',
                )}
                icon="FileText"
            />
            <AttendanceNav />
            <DataTable
                rows={timesheets.data}
                icon="FileText"
                empty={t(
                    'No timesheets yet. Sign your month under My attendance.',
                )}
                columns={[
                    {
                        label: 'Employee',
                        cell: (s) => (
                            <Link
                                href={`/office/timesheets/${s.id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {s.user.name}
                            </Link>
                        ),
                    },
                    { label: 'Month', cell: (s) => formatMonth(s.month) },
                    { label: 'Present', cell: (s) => s.totals.present },
                    { label: 'Absent', cell: (s) => s.totals.absent },
                    {
                        label: 'Hours',
                        cell: (s) => formatMinutes(s.totals.worked),
                    },
                    {
                        label: 'Status',
                        cell: (s) => <Status value={s.status} />,
                    },
                ]}
            />
            <Pagination page={timesheets} />
        </>
    );
}
