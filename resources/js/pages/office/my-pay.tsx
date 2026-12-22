import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { money, tzs } from '@/components/office/payroll-nav';
import { DataTable, PageHeader, Panel } from '@/components/office/ui';
import { formatDate, formatMonth } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Payslip } from '@/types/office';

type Props = {
    profile: {
        contract_type: string;
        contract_starts_on: string;
        contract_ends_on: string | null;
        payment_method: string;
        tax_status: string;
        grade: string | null;
        details: Record<string, string | null> | null;
    } | null;
    salary: number | null;
    payslips: (Payslip & { run: { month: string; paid_on: string } })[];
};

export default function MyPay({ profile, salary, payslips }: Props) {
    return (
        <>
            <PageHeader
                title={t('My pay')}
                subtitle={t('Only you and the payroll team can see this')}
                icon="Wallet"
            >
                <Link href="/office/overtime" className="btn-outline">
                    <Icon name="Timer" size={16} />
                    {t('Overtime')}
                </Link>
                <Link href="/office/loans" className="btn-outline">
                    <Icon name="Bank" size={16} />
                    {t('Loan or advance')}
                </Link>
            </PageHeader>
            <Panel
                title={t('My contract')}
                icon="IdentificationCard"
                className="mb-5"
            >
                {profile ? (
                    <>
                        <p className="text-3xl font-bold tabular-nums">
                            {salary === null ? '–' : tzs(salary)}
                        </p>
                        <p className="mb-4 text-(--o-muted)">
                            {t('Basic salary per month')}
                        </p>
                        <dl className="grid grid-cols-2 gap-4 md:grid-cols-4">
                            {(
                                [
                                    ['Contract', label(profile.contract_type)],
                                    ['Grade', profile.grade],
                                    [
                                        'Starts',
                                        formatDate(profile.contract_starts_on),
                                    ],
                                    [
                                        'Ends',
                                        formatDate(profile.contract_ends_on),
                                    ],
                                    ['Paid by', label(profile.payment_method)],
                                    ...Object.entries(
                                        profile.details ?? {},
                                    )
                                        .filter(([, v]) => v)
                                        .map(([k, v]) => [label(k), v]),
                                ] as [string, string | null][]
                            ).map(([k, v]) => (
                                <div key={k}>
                                    <dt className="text-xs text-(--o-muted)">
                                        {t(k)}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {v || '–'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <p className="mt-4 text-xs text-(--o-muted)">
                            {t(
                                'Is something wrong? Tell HR or Finance, only they can change it.',
                            )}
                        </p>
                    </>
                ) : (
                    <p className="text-(--o-muted)">
                        {t('HR has not added your pay details yet.')}
                    </p>
                )}
            </Panel>
            <DataTable
                rows={payslips}
                icon="FileText"
                empty={t('Your payslips appear here once salaries are paid.')}
                columns={[
                    {
                        label: 'Month',
                        cell: (p) => (
                            <span className="font-medium">
                                {formatMonth(p.run.month)}
                            </span>
                        ),
                    },
                    {
                        label: 'Gross',
                        className: money,
                        cell: (p) => tzs(p.gross),
                    },
                    {
                        label: 'Deductions',
                        className: money,
                        cell: (p) => tzs(p.gross - p.net),
                    },
                    {
                        label: 'Net',
                        className: money,
                        cell: (p) => <strong>{tzs(p.net)}</strong>,
                    },
                    { label: 'Paid', cell: (p) => formatDate(p.run.paid_on) },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => (
                            <a
                                href={`/office/payslips/${p.id}/pdf`}
                                className="btn-outline btn-xs"
                            >
                                <Icon name="DownloadSimple" size={14} />
                                PDF
                            </a>
                        ),
                    },
                ]}
            />
        </>
    );
}
