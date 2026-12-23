import { Link, usePage } from '@inertiajs/react';
import { accountFields } from '@/components/office/finance';
import type { AccountChoice } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    FileLinks,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { currencyDecimals, formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type {
    Approval, ApprovalStep,
    Attachment,
    Option,
    Paginated,
    Person,
} from '@/types/office';

type Props = {
    expenses: Paginated<{
        id: number;
        user_id: number;
        user: Person;
        project: Option | null;
        category: string;
        description: string;
        amount: number;
        currency: string;
        spent_on: string;
        status: string;
        payment_reference: string | null;
        project_id: number | null;
        attachments: Attachment[];
        approvals: Approval[];
        approval_steps: ApprovalStep[];
    }>;
    status: string | null;
    categories: string[];
    projects: Option[];
    currencies: string[];
    accounts: AccountChoice[];
};

export default function Expenses({
    expenses,
    status,
    categories,
    projects,
    currencies,
    accounts,
}: Props) {
    const { user, can } = usePage().props.auth;
    const fields: FieldDef[] = [
                        {
                            name: 'description',
                            label: 'Description',
                            required: true,
                        },
                        {
                            name: 'amount',
                            label: 'Amount',
                            required: true,
                            half: true,
                            placeholder: '15,000',
                        },
                        {
                            name: 'currency',
                            label: 'Currency',
                            type: 'select',
                            half: true,
                            options: currencies.map((c) => ({
                                id: c,
                                name: c,
                            })),
                        },
                        {
                            name: 'category',
                            label: 'Category',
                            type: 'select',
                            half: true,
                            options: categories.map((c) => ({
                                id: c,
                                name: label(c),
                            })),
                        },
                        {
                            name: 'spent_on',
                            label: 'Date',
                            type: 'date',
                            required: true,
                            half: true,
                            max: isoDate(),
                        },
                        {
                            name: 'project_id',
                            label: 'Project',
                            type: 'select',
                            options: projects,
                            none: 'No project',
                        },
                        {
                            name: 'receipt',
                            label: 'Receipt',
                            type: 'file',
                            hint: 'A photo or PDF, up to 20 MB.',
                        },
                    ];

    return (
        <>
            <PageHeader
                title={t('Expenses')}
                subtitle={t('Claim back money you spent for work')}
                icon="Receipt"
            >
                <FormDialog
                    trigger={t('New expense')}
                    icon="Plus"
                    title={t('New expense')}
                    fields={fields}
                    initial={{ spent_on: isoDate() }}
                    action="/office/expenses"
                    submit="Send for approval"
                />
            </PageHeader>
            <nav className="tabs mb-4" aria-label={t('Status')}>
                {[null, 'pending', 'approved', 'paid', 'rejected', 'cancelled'].map((s) => (
                    <Link
                        key={s ?? 'all'}
                        href={`/office/expenses${s ? `?status=${s}` : ''}`}
                        className="tab"
                        aria-pressed={status === s}
                        aria-current={status === s ? 'page' : undefined}
                    >
                        {s ? label(s) : t('All')}
                    </Link>
                ))}
            </nav>
            <DataTable
                rows={expenses.data}
                empty={t('No expenses yet.')}
                icon="Receipt"
                columns={[
                    {
                        label: 'Expense',
                        cell: (e) => (
                            <>
                                <span className="font-medium">
                                    {e.description}
                                </span>
                                <p className="text-xs text-(--o-muted)">
                                    {label(e.category)}
                                    {e.project && ` · ${e.project.name}`}
                                </p>
                                <FileLinks files={e.attachments} />
                            </>
                        ),
                    },
                    { label: 'Employee', cell: (e) => e.user.name },
                    { label: 'Date', cell: (e) => formatDate(e.spent_on) },
                    {
                        label: 'Amount',
                        className: 'text-right tabular-nums whitespace-nowrap',
                        cell: (e) => formatMoney(e.amount, e.currency),
                    },
                    {
                        label: 'Status',
                        cell: (e) => (
                            <>
                                <Status value={e.status} />
                                <Decision approvals={e.approvals} steps={e.approval_steps} />
                                {e.payment_reference && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {t('Paid with :ref', { ref: e.payment_reference })}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (e) => (
                            <span className="inline-flex flex-wrap justify-end gap-1.5">
                                {e.status === 'pending' && e.user_id === user.id && (
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit expense')}
                                        fields={fields}
                                        initial={{
                                            description: e.description,
                                            amount: String(e.amount / 10 ** currencyDecimals(e.currency)),
                                            currency: e.currency,
                                            category: e.category,
                                            spent_on: e.spent_on.slice(0, 10),
                                            project_id: e.project_id,
                                        }}
                                        action={`/office/expenses/${e.id}`}
                                        method="put"
                                    />
                                )}
                                {e.status === 'pending' &&
                                    (e.user_id === user.id ? (
                                        <ActionButton
                                            href={`/office/expenses/${e.id}/cancel`}
                                            icon="X"
                                        >
                                            {t('Cancel')}
                                        </ActionButton>
                                    ) : (
                                        can.includes('spending.approve') && (
                                            <DecideButtons item={`expense:${e.id}`}
                                                href={`/office/expenses/${e.id}/decide`}
                                            />
                                        )
                                    ))}
                                {e.status === 'approved' &&
                                    can.includes('finance.manage') && (
                                        <FormDialog
                                            trigger={t('Mark as paid')}
                                            icon="Money"
                                            small
                                            title={t('Mark as paid')}
                                            fields={[
                                                { name: 'paid_on', label: 'Date', type: 'date', required: true, max: isoDate() },
                                                ...accountFields(accounts, e.currency),
                                                { name: 'payment_reference', label: 'Payment reference', hint: 'For example the bank or M-Pesa transaction number.' },
                                            ]}
                                            initial={{ paid_on: isoDate() }}
                                            action={`/office/expenses/${e.id}/pay`}
                                            submit="Mark as paid"
                                        />
                                    )}
                                {e.status === 'paid' && can.includes('finance.manage') && (
                                    <ActionButton
                                        href={`/office/expenses/${e.id}/unpay`}
                                        icon="ArrowUUpLeft"
                                        title={t('Not paid after all')}
                                        confirm={t('Take this payment back? The claim waits for payment again.')}
                                    />
                                )}
                                {(e.status === 'rejected' || e.status === 'cancelled') && e.user_id === user.id && (
                                    <ActionButton
                                        href={`/office/expenses/${e.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Delete')}
                                        confirm={t('Delete this expense and its receipt?')}
                                    />
                                )}
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={expenses} />
        </>
    );
}
