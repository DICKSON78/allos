import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { PayrollNav, money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    PageHeader,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatDateTime, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, PayrollRun, Payslip, Person } from '@/types/office';
import { CostChart, cost } from './index';

type Adjustment = {
    id: number;
    user: Person;
    user_id: number;
    kind: string;
    name: string;
    amount: number;
    taxable: boolean;
    pensionable: boolean;
};

type Props = {
    run: PayrollRun;
    payslips: Payslip[];
    adjustments: Adjustment[];
    employees: Option[];
    exports: string[];
};

const reportNames: Record<string, string> = {
    register: 'Payroll register',
    payments: 'Payment file for the bank',
    paye: 'PAYE return',
    nssf: 'NSSF contributions',
    wcf: 'WCF contributions',
    heslb: 'HESLB deductions',
};

const adjustmentFields: FieldDef[] = [
    {
        name: 'kind',
        label: 'Type',
        type: 'select',
        half: true,
        options: [
            { id: 'earning', name: t('Paid to the employee') },
            { id: 'deduction', name: t('Taken from the employee') },
        ],
    },
    {
        name: 'amount',
        label: 'Amount (TZS)',
        required: true,
        half: true,
        placeholder: '100,000',
    },
    {
        name: 'name',
        label: 'Name on the payslip',
        required: true,
        placeholder: 'Bonus',
    },
    { name: 'taxable', label: 'Counts for PAYE', type: 'checkbox', half: true },
    {
        name: 'pensionable',
        label: 'Counts for NSSF',
        type: 'checkbox',
        half: true,
    },
];

export default function Run({
    run,
    payslips,
    adjustments,
    employees,
    exports,
}: Props) {
    const { user, can } = usePage().props.auth;
    const [query, setQuery] = useState('');
    const manage = can.includes('payroll.manage');
    const draft = run.status === 'draft';
    const url = `/office/payroll/runs/${run.id}`;
    const final = ['approved', 'paid'].includes(run.status);
    const shown = payslips.filter((p) =>
        `${p.name} ${p.department ?? ''}`
            .toLowerCase()
            .includes(query.toLowerCase()),
    );

    return (
        <>
            <PageHeader
                title={t('Payroll for :month', {
                    month: formatMonth(run.month),
                })}
                subtitle={
                    run.calculated_at
                        ? t('Calculated :when', {
                              when: formatDateTime(run.calculated_at),
                          })
                        : undefined
                }
                icon="Money"
                back="/office/payroll"
                badge={<Status value={run.status} />}
            >
                {manage && draft && (
                    <>
                        <ActionButton
                            href={url}
                            method="delete"
                            icon="Trash"
                            title={t('Delete draft')}
                            confirm={t(
                                'Delete this draft? One-off amounts for the month are kept.',
                            )}
                        />
                        <ActionButton
                            href={`${url}/calculate`}
                            icon="ArrowClockwise"
                        >
                            {t('Calculate again')}
                        </ActionButton>
                        <ActionButton
                            href={`${url}/submit`}
                            icon="PaperPlaneTilt"
                            variant="primary"
                        >
                            {t('Send for approval')}
                        </ActionButton>
                    </>
                )}
                {run.status === 'submitted' &&
                    can.includes('payroll.approve') &&
                    run.prepared_by !== user.id && (
                        <DecideButtons href={`${url}/decide`} />
                    )}
                {run.status === 'approved' &&
                    can.includes('payroll.approve') && (
                        <ActionButton
                            href={`${url}/reopen`}
                            icon="ArrowUUpLeft"
                            confirm={t(
                                'Reopen this payroll? Only do this when no money has been sent.',
                            )}
                        >
                            {t('Reopen')}
                        </ActionButton>
                    )}
                {run.status === 'approved' && manage && (
                    <FormDialog
                        trigger={t('Mark as paid')}
                        icon="Money"
                        small
                        title={t('Mark as paid')}
                        subtitle={t(
                            'Do this after the bank has the payment file. Employees get their payslips, and the payroll can no longer be changed.',
                        )}
                        fields={[
                            {
                                name: 'paid_on',
                                label: 'Payment date',
                                type: 'date',
                                required: true,
                                half: true,
                                max: isoDate(),
                            },
                            {
                                name: 'payment_reference',
                                label: 'Bank reference',
                                half: true,
                            },
                        ]}
                        initial={{ paid_on: isoDate() }}
                        action={`${url}/pay`}
                        submit="Mark as paid"
                    />
                )}
            </PageHeader>
            <PayrollNav />
            {run.status === 'submitted' && run.prepared_by === user.id && (
                <Notice>
                    {t('Waiting for approval by somebody else.')}
                </Notice>
            )}
            {draft && run.note && (
                <Notice>
                    {t('Sent back: :note', { note: run.note })}
                </Notice>
            )}
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    name={t('Payslips')}
                    value={run.payslips_count}
                    icon="FileText"
                />
                <StatTile
                    name={t('Gross pay, TZS')}
                    value={(run.gross ?? 0).toLocaleString('en-US')}
                    icon="Coins"
                />
                <StatTile
                    name={t('Net to pay out, TZS')}
                    value={(run.net ?? 0).toLocaleString('en-US')}
                    icon="Money"
                />
                <StatTile
                    name={t('Total cost, TZS')}
                    value={(cost(run)).toLocaleString('en-US')}
                    icon="Buildings"
                />
            </div>
            {!!run.warnings?.length && (
                <Panel
                    title={t('Please check')}
                    icon="Warning"
                    className="mb-5"
                >
                    <ul className="divide-y divide-(--o-border)">
                        {run.warnings.map((w, i) => (
                            <li
                                key={i}
                                className="flex items-start gap-2.5 py-2.5"
                            >
                                <Icon
                                    name={w.blocks ? 'XCircle' : 'WarningCircle'}
                                    size={18}
                                    className={
                                        w.blocks
                                            ? 'text-(--o-danger)'
                                            : 'text-amber-600'
                                    }
                                />
                                <span>
                                    <Link
                                        href={`/office/payroll/employees/${w.user_id}`}
                                        className="font-medium text-(--o-primary-dark) hover:underline"
                                    >
                                        {w.name}
                                    </Link>{' '}
                                    {t(w.message)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-base font-semibold">{t('Payslips')}</h2>
                <input
                    type="search"
                    className="form-input max-w-64"
                    placeholder={t('Search')}
                    aria-label={t('Search payslips')}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            <DataTable
                rows={shown}
                icon="FileText"
                empty={t('No payslips.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (p) => (
                            <>
                                <Link
                                    href={`/office/payroll/payslips/${p.id}`}
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {p.name}
                                </Link>
                                <p className="text-xs text-(--o-muted)">
                                    {[p.job_title, p.department]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Basic',
                        className: money,
                        cell: (p) => p.basic.toLocaleString('en-US'),
                    },
                    {
                        label: 'Gross',
                        className: money,
                        cell: (p) => p.gross.toLocaleString('en-US'),
                    },
                    {
                        label: 'PAYE',
                        className: money,
                        cell: (p) => p.paye.toLocaleString('en-US'),
                    },
                    {
                        label: 'NSSF',
                        className: money,
                        cell: (p) => p.nssf_employee.toLocaleString('en-US'),
                    },
                    {
                        label: 'Other',
                        className: money,
                        cell: (p) =>
                            (p.heslb + p.other_deductions).toLocaleString(
                                'en-US',
                            ),
                    },
                    {
                        label: 'Net',
                        className: money,
                        cell: (p) => (
                            <strong
                                className={p.net < 0 ? 'text-(--o-danger)' : ''}
                            >
                                {p.net.toLocaleString('en-US')}
                            </strong>
                        ),
                    },
                ]}
            />
            <div className="mt-5 grid items-start gap-5 xl:grid-cols-2">
                <Panel
                    title={t('One-off amounts this month')}
                    icon="Coins"
                    actions={
                        manage &&
                        draft && (
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                title={t('Add a one-off amount')}
                                subtitle={t(
                                    'A bonus, a refund or a penalty for this month only.',
                                )}
                                fields={[
                                    {
                                        name: 'user_ids',
                                        label: 'Employees',
                                        type: 'people',
                                        options: employees,
                                        required: true,
                                    },
                                    ...adjustmentFields,
                                ]}
                                initial={{ taxable: true, pensionable: true }}
                                action={`${url}/adjustments`}
                            />
                        )
                    }
                >
                    {adjustments.length === 0 && (
                        <p className="text-(--o-muted)">{t('None.')}</p>
                    )}
                    <ul className="divide-y divide-(--o-border)">
                        {adjustments.map((a) => (
                            <li
                                key={a.id}
                                className="flex flex-wrap items-center gap-2 py-2.5"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {a.user.name}
                                    </span>
                                    <span className="block text-xs text-(--o-muted)">
                                        {a.name}
                                    </span>
                                </span>
                                <span className="tabular-nums">
                                    {a.kind === 'deduction' && '− '}
                                    {tzs(a.amount)}
                                </span>
                                {manage && draft && (
                                    <>
                                        <FormDialog
                                            icon="PencilSimple"
                                            small
                                            variant="outline"
                                            triggerTitle={t('Edit')}
                                            title={a.user.name}
                                            fields={adjustmentFields}
                                            initial={{ ...a, user: null }}
                                            action={`${url}/adjustments/${a.id}`}
                                            method="put"
                                        />
                                        <ActionButton
                                            href={`${url}/adjustments/${a.id}`}
                                            method="delete"
                                            icon="Trash"
                                            title={t('Remove')}
                                            confirm={t('Remove this amount?')}
                                        />
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Files and returns')} icon="DownloadSimple">
                    <ul className="divide-y divide-(--o-border)">
                        {exports.map((e) => (
                            <li
                                key={e}
                                className="flex items-center gap-3 py-2.5"
                            >
                                <span className="flex-1">
                                    {t(reportNames[e])}
                                </span>
                                {e === 'register' || final ? (
                                    <a
                                        href={`${url}/export/${e}`}
                                        className="btn-outline btn-xs"
                                    >
                                        <Icon name="DownloadSimple" size={14} />
                                        CSV
                                    </a>
                                ) : (
                                    <span className="text-xs text-(--o-muted)">
                                        {t('After approval')}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </Panel>
                {!!run.gross && (
                    <Panel title={t('Where the money goes')} icon="ChartBar">
                        <CostChart run={run} />
                        <p className="mt-4 text-xs text-(--o-muted)">
                            {run.sdl
                                ? t('SDL this month: :amount', {
                                      amount: tzs(run.sdl),
                                  })
                                : t(
                                      'No SDL: there are fewer employees than the minimum under Tax and rates.',
                                  )}
                        </p>
                    </Panel>
                )}
                <Panel title={t('History')} icon="Clock">
                    <p className="mb-2 text-(--o-muted)">
                        {t('Prepared by :name', { name: run.preparer.name })}
                        {run.approver &&
                            `. ${t('Approved by :name', { name: run.approver.name })}`}
                        {run.paid_on &&
                            `. ${t('Paid')} ${formatDate(run.paid_on)}${run.payment_reference ? ` (${run.payment_reference})` : ''}`}
                    </p>
                    <ActivityList items={run.activities ?? []} />
                </Panel>
            </div>
        </>
    );
}

export function ActivityList({
    items,
}: {
    items: NonNullable<PayrollRun['activities']>;
}) {
    return (
        <ul className="space-y-2 text-sm">
            {items.map((a) => (
                <li key={a.id}>
                    <strong className="font-medium">
                        {a.user?.name ?? label('system')}
                    </strong>{' '}
                    {a.description}
                    <span className="block text-xs text-(--o-muted)">
                        {formatDateTime(a.created_at)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function Notice({ children }: { children: React.ReactNode }) {
    return (
        <p className="mb-5 flex items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
            <Icon name="Info" size={18} />
            {children}
        </p>
    );
}
