import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { accountFields } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    Modal,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMonth, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Option, Paginated, Person } from '@/types/office';

type Loan = {
    id: number;
    user_id: number;
    user: Person;
    kind: string;
    amount: number;
    installment: number;
    starts_on: string;
    reason: string;
    status: string;
    balance: number;
    approvals: Approval[];
    approval_steps: ApprovalStep[];
    repayments: {
        id: number;
        amount: number;
        paid_on: string;
        note: string | null;
        payslip_id: number | null;
    }[];
};

const fields: FieldDef[] = [
    {
        name: 'kind',
        label: 'Type',
        type: 'select',
        options: [
            { id: 'advance', name: t('Salary advance') },
            { id: 'loan', name: t('Staff loan') },
        ],
    },
    {
        name: 'amount',
        label: 'Amount (TZS)',
        required: true,
        half: true,
        placeholder: '500,000',
    },
    {
        name: 'installment',
        label: 'Paid back per month (TZS)',
        required: true,
        half: true,
        placeholder: '100,000',
    },
    {
        name: 'month',
        label: 'Repayments start in',
        type: 'month',
        required: true,
    },
    { name: 'reason', label: 'Reason', required: true },
];

export default function Loans({
    loans,
    users,
    accounts,
}: {
    loans: Paginated<Loan>;
    users: Option[];
    accounts: AccountChoice[];
}) {
    const { user, can } = usePage().props.auth;
    const manage = can.includes('payroll.manage');

    return (
        <>
            <PageHeader
                title={t('Loans and advances')}
                subtitle={t(
                    'Interest-free money from the company, paid back from the salary',
                )}
                icon="Bank"
            >
                <FormDialog
                    trigger={t('New request')}
                    icon="Plus"
                    title={t('Loan or advance')}
                    fields={[
                        ...(manage
                            ? [
                                  {
                                      name: 'user_id',
                                      label: 'For',
                                      type: 'select' as const,
                                      options: users.filter(
                                          (u) => u.id !== user.id,
                                      ),
                                      none: 'Myself',
                                  },
                              ]
                            : []),
                        ...fields,
                    ]}
                    initial={{ month: isoDate(31).slice(0, 7) }}
                    action="/office/loans"
                    submit="Send for approval"
                />
            </PageHeader>
            <DataTable
                rows={loans.data}
                icon="Bank"
                empty={t('No loans yet.')}
                columns={[
                    {
                        label: 'Loan',
                        cell: (l) => (
                            <>
                                <span className="font-medium">{l.reason}</span>
                                <p className="text-xs text-(--o-muted)">
                                    {t(
                                        l.kind === 'advance'
                                            ? 'Salary advance'
                                            : 'Staff loan',
                                    )}
                                    {` · ${l.user.name}`}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Amount',
                        className: money,
                        cell: (l) => tzs(l.amount),
                    },
                    {
                        label: 'Per month',
                        className: money,
                        cell: (l) => (
                            <>
                                {tzs(l.installment)}
                                <p className="text-xs text-(--o-muted)">
                                    {t('from :month', {
                                        month: formatMonth(l.starts_on),
                                    })}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Still owed',
                        className: money,
                        cell: (l) =>
                            ['active', 'completed'].includes(l.status)
                                ? tzs(l.balance)
                                : '–',
                    },
                    {
                        label: 'Status',
                        cell: (l) => (
                            <>
                                <Status value={l.status} />
                                <Decision approvals={l.approvals} steps={l.approval_steps} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (l) => {
                            const url = `/office/loans/${l.id}`;
                            const mine = l.user_id === user.id;

                            return (
                                <span className="inline-flex flex-wrap justify-end gap-1.5">
                                    {l.status === 'pending' && (
                                        <>
                                            {(mine || manage) && (
                                                <FormDialog
                                                    icon="PencilSimple"
                                                    small
                                                    variant="outline"
                                                    triggerTitle={t('Edit')}
                                                    title={t('Loan or advance')}
                                                    fields={fields}
                                                    initial={{
                                                        kind: l.kind,
                                                        amount: l.amount,
                                                        installment:
                                                            l.installment,
                                                        reason: l.reason,
                                                        month: l.starts_on.slice(
                                                            0,
                                                            7,
                                                        ),
                                                    }}
                                                    action={url}
                                                    method="put"
                                                />
                                            )}
                                            {mine ? (
                                                <ActionButton
                                                    href={`${url}/cancel`}
                                                    icon="X"
                                                >
                                                    {t('Cancel')}
                                                </ActionButton>
                                            ) : (
                                                can.includes(
                                                    'payroll.approve',
                                                ) && (
                                                    <DecideButtons item={`loan:${l.id}`}
                                                        href={`${url}/decide`}
                                                    />
                                                )
                                            )}
                                        </>
                                    )}
                                    {l.status === 'approved' && manage && (
                                        <FormDialog
                                            trigger={t('Pay out')}
                                            icon="Money"
                                            small
                                            title={t('Pay out')}
                                            fields={[
                                                {
                                                    name: 'paid_out_on',
                                                    label: 'Given on',
                                                    type: 'date',
                                                    required: true,
                                                    max: isoDate(),
                                                },
                                                ...accountFields(accounts, 'TZS'),
                                            ]}
                                            initial={{ paid_out_on: isoDate() }}
                                            action={`${url}/pay-out`}
                                        />
                                    )}
                                    {['active', 'completed'].includes(
                                        l.status,
                                    ) && (
                                        <Repayments loan={l} manage={manage} />
                                    )}
                                    {l.status === 'active' && manage && (
                                        <FormDialog
                                            trigger={t('Repay')}
                                            icon="Coins"
                                            small
                                            variant="outline"
                                            title={t(
                                                'Repayment outside the payroll',
                                            )}
                                            fields={[
                                                {
                                                    name: 'amount',
                                                    label: 'Amount (TZS)',
                                                    required: true,
                                                    half: true,
                                                },
                                                {
                                                    name: 'paid_on',
                                                    label: 'Date',
                                                    type: 'date',
                                                    required: true,
                                                    half: true,
                                                    max: isoDate(),
                                                },
                                                ...accountFields(accounts, 'TZS'),
                                                { name: 'note', label: 'Note' },
                                            ]}
                                            initial={{
                                                paid_on: isoDate(),
                                                amount: l.balance,
                                            }}
                                            action={`${url}/repayments`}
                                        />
                                    )}
                                </span>
                            );
                        },
                    },
                ]}
            />
            <Pagination page={loans} />
        </>
    );
}

function Repayments({ loan, manage }: { loan: Loan; manage: boolean }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                className="btn-outline btn-xs"
                onClick={() => setOpen(true)}
            >
                {t('Repayments (:n)', { n: loan.repayments.length })}
            </button>
            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title={t('Repayments')}
                subtitle={`${loan.user.name}: ${loan.reason}`}
            >
                <ul className="divide-y divide-(--o-border)">
                    {loan.repayments.map((r) => (
                        <li key={r.id} className="flex items-center gap-3 py-2.5">
                            <span className="flex-1">
                                {formatDate(r.paid_on)}
                                <span className="block text-xs text-(--o-muted)">
                                    {r.payslip_id
                                        ? t('From the salary')
                                        : (r.note ?? t('Paid directly'))}
                                </span>
                            </span>
                            <span className="tabular-nums">
                                {tzs(r.amount)}
                            </span>
                            {manage && !r.payslip_id && (
                                <ActionButton
                                    href={`/office/loans/${loan.id}/repayments/${r.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this repayment?')}
                                />
                            )}
                        </li>
                    ))}
                </ul>
                {loan.repayments.length === 0 && (
                    <p className="text-(--o-muted)">{t('None yet.')}</p>
                )}
            </Modal>
        </>
    );
}
