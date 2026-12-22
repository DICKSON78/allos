import { Link, usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import { PayrollNav, money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatMonth, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Props = {
    revisions: Paginated<{
        id: number;
        user_id: number;
        user: Person & { job_title: string | null };
        basic_salary: number;
        current: number | null;
        effective_on: string;
        reason: string;
        status: string;
        proposed_by: number;
        proposer: Person;
        decider: Person | null;
    }>;
    pending: number;
    grades: Option[];
    departments: Option[];
};

export default function Salaries({
    revisions,
    pending,
    grades,
    departments,
}: Props) {
    const { user, can } = usePage().props.auth;
    const approve = can.includes('payroll.approve');
    const manage = can.includes('payroll.manage');

    return (
        <>
            <PageHeader
                title={t('Salary planning')}
                subtitle={t(
                    'Plan raises ahead. Each one starts in its month, once approved.',
                )}
                icon="ChartLineUp"
            >
                {approve && pending > 0 && (
                    <ActionButton
                        href="/office/payroll/salaries/decide"
                        data={{ all: true, approve: true }}
                        icon="Check"
                        confirm={t(
                            'Approve every waiting salary? The ones you proposed yourself, and your own, are left out.',
                        )}
                    >
                        {t('Approve all (:n)', { n: pending })}
                    </ActionButton>
                )}
                {manage && (
                    <FormDialog
                        trigger={t('Raise for a group')}
                        icon="ChartLineUp"
                        title={t('Raise for a group')}
                        subtitle={t(
                            'Everybody in the group gets the same percentage. People who already have a proposal waiting are left out.',
                        )}
                        fields={[
                            {
                                name: 'percent',
                                label: 'Raise in %',
                                type: 'number',
                                step: '0.01',
                                min: '0.01',
                                required: true,
                                half: true,
                            },
                            {
                                name: 'month',
                                label: 'From month',
                                type: 'month',
                                required: true,
                                half: true,
                            },
                            {
                                name: 'pay_grade_id',
                                label: 'Grade',
                                type: 'select',
                                half: true,
                                options: grades,
                                none: 'All grades',
                            },
                            {
                                name: 'department_id',
                                label: 'Department',
                                type: 'select',
                                half: true,
                                options: departments,
                                none: 'All departments',
                            },
                            {
                                name: 'reason',
                                label: 'Reason',
                                required: true,
                                placeholder: 'Yearly review',
                            },
                        ]}
                        initial={{ month: isoDate(31).slice(0, 7) }}
                        action="/office/payroll/salaries/review"
                        submit="Send for approval"
                    />
                )}
            </PageHeader>
            <PayrollNav />
            <DataTable
                rows={revisions.data}
                icon="ChartLineUp"
                empty={t(
                    'No salaries yet. Set the first one on the page of an employee.',
                )}
                columns={[
                    {
                        label: 'Employee',
                        cell: (r) => (
                            <Link
                                href={`/office/payroll/employees/${r.user_id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {r.user.name}
                            </Link>
                        ),
                    },
                    {
                        label: 'Now',
                        className: money,
                        cell: (r) => (r.current ? tzs(r.current) : '–'),
                    },
                    {
                        label: 'New',
                        className: money,
                        cell: (r) => (
                            <>
                                <strong>{tzs(r.basic_salary)}</strong>
                                {!!r.current && r.status === 'pending' && (
                                    <p className="text-xs text-(--o-muted)">
                                        {(
                                            (r.basic_salary / r.current - 1) *
                                            100
                                        ).toFixed(1)}
                                        %
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'From',
                        cell: (r) => formatMonth(r.effective_on),
                    },
                    {
                        label: 'Reason',
                        cell: (r) => (
                            <>
                                {r.reason}
                                <p className="text-xs text-(--o-muted)">
                                    {r.proposer.name}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (r) => (
                            <>
                                <Status value={r.status} />
                                {r.decider && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {r.decider.name}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (r) =>
                            r.status === 'pending' && (
                                <span className="inline-flex gap-1.5">
                                    {approve &&
                                        r.proposed_by !== user.id &&
                                        r.user_id !== user.id && (
                                            <>
                                                <Decide id={r.id} yes />
                                                <Decide id={r.id} />
                                            </>
                                        )}
                                    {manage && (
                                        <ActionButton
                                            href={`/office/payroll/salaries/${r.id}`}
                                            method="delete"
                                            icon="Trash"
                                            title={t('Remove proposal')}
                                            confirm={t(
                                                'Remove this proposal?',
                                            )}
                                        />
                                    )}
                                </span>
                            ),
                    },
                ]}
            />
            <Pagination page={revisions} />
        </>
    );
}

function Decide({ id, yes = false }: { id: number; yes?: boolean }) {
    return (
        <ActionButton
            href="/office/payroll/salaries/decide"
            data={{ id, approve: yes }}
            icon={yes ? 'Check' : 'X'}
            variant={yes ? 'primary' : 'outline'}
        >
            {t(yes ? 'Approve' : 'Reject')}
        </ActionButton>
    );
}
