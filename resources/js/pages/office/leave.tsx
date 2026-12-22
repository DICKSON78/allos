import { usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    PageHeader,
    Pagination,
    Panel,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, Option, Paginated, Person } from '@/types/office';

type Props = {
    balances: {
        id: number;
        name: string;
        paid: boolean;
        allowance: number;
        approved: number;
        pending: number;
        remaining: number;
    }[];
    types: (Option & { days_per_year: number })[];
    requests: Paginated<{
        id: number;
        user_id: number;
        user: Person;
        type: Option;
        starts_on: string;
        ends_on: string;
        days: number;
        reason: string | null;
        status: string;
        approvals: Approval[];
    }>;
};

export default function Leave({ balances, types, requests }: Props) {
    const { user, can } = usePage().props.auth;
    const typeFields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true },
        {
            name: 'days_per_year',
            label: 'Working days per year',
            type: 'number',
            min: '0',
            required: true,
        },
        {
            name: 'paid',
            label: 'The salary continues during this leave',
            type: 'checkbox',
        },
    ];

    return (
        <>
            <PageHeader
                title={t('Leave')}
                subtitle={t('Requests and days left this year')}
                icon="CalendarCheck"
            >
                {can.includes('people.manage') && (
                    <FormDialog
                        trigger={t('Add leave type')}
                        icon="Plus"
                        variant="outline"
                        title={t('Add leave type')}
                        fields={typeFields}
                        initial={{ paid: true }}
                        action="/office/leave-types"
                    />
                )}
                <FormDialog
                    trigger={t('Request leave')}
                    icon="CalendarCheck"
                    title={t('Request leave')}
                    subtitle={t(
                        'Monday to Friday are counted. Public holidays are not taken off automatically.',
                    )}
                    fields={[
                        {
                            name: 'leave_type_id',
                            label: 'Type',
                            type: 'select',
                            options: types,
                        },
                        {
                            name: 'starts_on',
                            label: 'First day',
                            type: 'date',
                            required: true,
                            half: true,
                        },
                        {
                            name: 'ends_on',
                            label: 'Last day',
                            type: 'date',
                            required: true,
                            half: true,
                        },
                        {
                            name: 'reason',
                            label: 'Reason',
                            type: 'textarea',
                            rows: 3,
                        },
                    ]}
                    action="/office/leave"
                    submit="Send request"
                />
            </PageHeader>
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {balances.map((b) => (
                    <Panel
                        key={b.id}
                        title={b.name}
                        icon="CalendarCheck"
                        actions={
                            can.includes('people.manage') && (
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit leave type')}
                                    fields={typeFields}
                                    initial={{
                                        name: b.name,
                                        days_per_year: b.allowance,
                                        paid: b.paid,
                                    }}
                                    action={`/office/leave-types/${b.id}`}
                                    method="put"
                                />
                            )
                        }
                    >
                        <p className="text-2xl font-semibold">
                            {b.remaining}{' '}
                            <span className="text-sm font-normal text-(--o-muted)">
                                {t('of :n days left', { n: b.allowance })}
                            </span>
                        </p>
                        {!b.paid && (
                            <p className="mt-1 text-xs text-(--o-muted)">
                                {t('Unpaid: taken off the salary')}
                            </p>
                        )}
                        {b.pending > 0 && (
                            <p className="mt-1 text-xs text-(--o-muted)">
                                {t(':n days waiting for approval', {
                                    n: b.pending,
                                })}
                            </p>
                        )}
                    </Panel>
                ))}
            </div>
            <DataTable
                rows={requests.data}
                empty={t('No leave requests yet.')}
                icon="CalendarCheck"
                columns={[
                    {
                        label: 'Employee',
                        cell: (r) => (
                            <span className="font-medium">{r.user.name}</span>
                        ),
                    },
                    { label: 'Type', cell: (r) => r.type.name },
                    {
                        label: 'Dates',
                        cell: (r) => (
                            <>
                                {formatDate(r.starts_on)} –{' '}
                                {formatDate(r.ends_on)}
                                {r.reason && (
                                    <p className="max-w-xs text-xs text-(--o-muted)">
                                        {r.reason}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    { label: 'Days', cell: (r) => r.days },
                    {
                        label: 'Status',
                        cell: (r) => (
                            <>
                                <Status value={r.status} />
                                <Decision approvals={r.approvals} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (r) =>
                            r.status === 'pending' &&
                            (r.user_id === user.id ? (
                                <ActionButton
                                    href={`/office/leave/${r.id}/cancel`}
                                    icon="X"
                                >
                                    {t('Cancel')}
                                </ActionButton>
                            ) : (
                                can.includes('leave.approve') && (
                                    <DecideButtons
                                        href={`/office/leave/${r.id}/decide`}
                                    />
                                )
                            )),
                    },
                ]}
            />
            <Pagination page={requests} />
        </>
    );
}
