import { usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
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
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type {
    Approval,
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
        attachments: Attachment[];
        approvals: Approval[];
    }>;
    categories: string[];
    projects: Option[];
    currencies: string[];
};

export default function Expenses({
    expenses,
    categories,
    projects,
    currencies,
}: Props) {
    const { user, can } = usePage().props.auth;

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
                    fields={[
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
                    ]}
                    initial={{ spent_on: isoDate() }}
                    action="/office/expenses"
                    submit="Send for approval"
                />
            </PageHeader>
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
                                <Decision approvals={e.approvals} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (e) => (
                            <>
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
                                            <DecideButtons
                                                href={`/office/expenses/${e.id}/decide`}
                                            />
                                        )
                                    ))}
                                {e.status === 'approved' &&
                                    can.includes('finance.manage') && (
                                        <ActionButton
                                            href={`/office/expenses/${e.id}/pay`}
                                            icon="Money"
                                            variant="primary"
                                        >
                                            {t('Mark as paid')}
                                        </ActionButton>
                                    )}
                            </>
                        ),
                    },
                ]}
            />
            <Pagination page={expenses} />
        </>
    );
}
