import { usePage } from '@inertiajs/react';
import { useState } from 'react';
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
    Panel,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Attachment, Option, Paginated, Person } from '@/types/office';

type Props = {
    balances: {
        id: number;
        name: string;
        days: number;
        pay_percent: number;
        cycle_years: number;
        calendar_days: boolean;
        accrues: boolean;
        note: string | null;
        allowance: number;
        approved: number;
        pending: number;
        remaining: number;
    }[];
    types: Option[];
    team: { id: number; name: string; left: Record<string, number> }[];
    adjustments: {
        id: number;
        user: Person;
        type: Option;
        adder: Person | null;
        year: number;
        days: number;
        reason: string;
    }[];
    users: Option[];
    requests: Paginated<{
        id: number;
        user_id: number;
        user: Person;
        leave_type_id: number;
        type: Option;
        starts_on: string;
        ends_on: string;
        days: number;
        reason: string | null;
        status: string;
        attachments: Attachment[];
        approvals: Approval[];
        approval_steps: ApprovalStep[];
    }>;
};

export default function Leave({
    balances,
    types,
    requests,
    team,
    adjustments,
    users,
}: Props) {
    const { user, can } = usePage().props.auth;
    const manage = can.includes('people.manage');
    const [view, setView] = useState<'requests' | 'team' | 'changes'>(
        'requests',
    );
    const typeFields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true },
        {
            name: 'days',
            label: 'Days',
            type: 'number',
            min: '0',
            required: true,
            half: true,
        },
        {
            name: 'cycle_years',
            label: 'Given every … years',
            type: 'number',
            min: '1',
            max: '5',
            required: true,
            half: true,
        },
        {
            name: 'pay_percent',
            label: 'Pay during this leave (%)',
            type: 'number',
            min: '0',
            max: '100',
            required: true,
            half: true,
            hint: 'Payroll takes the rest off the salary.',
        },
        {
            name: 'calendar_days',
            label: 'Weekends and public holidays count too',
            type: 'checkbox',
        },
        {
            name: 'accrues',
            label: 'New employees get only a share in their first year',
            type: 'checkbox',
        },
        { name: 'note', label: 'Explanation for employees' },
    ];

    const requestFields: FieldDef[] = [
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
                        {
                            name: 'proof',
                            label: 'Medical certificate or other proof',
                            type: 'file',
                            hint: 'You can also add it later while the request waits.',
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
                        initial={{ pay_percent: 100, cycle_years: 1 }}
                        action="/office/leave-types"
                    />
                )}
                <FormDialog
                    trigger={t('Request leave')}
                    icon="CalendarCheck"
                    title={t('Request leave')}
                    subtitle={t(
                        'Each kind of leave shows whether weekends and holidays count.',
                    )}
                    fields={requestFields}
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
                            manage && (
                                <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit leave type')}
                                    fields={typeFields}
                                    initial={{
                                        name: b.name,
                                        days: b.days,
                                        cycle_years: b.cycle_years,
                                        pay_percent: b.pay_percent,
                                        calendar_days: b.calendar_days,
                                        accrues: b.accrues,
                                        note: b.note,
                                    }}
                                    action={`/office/leave-types/${b.id}`}
                                    method="put"
                                />
                                <ActionButton
                                    href={`/office/leave-types/${b.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t('Delete this leave type?')}
                                />
                                </span>
                            )
                        }
                    >
                        <p className="text-2xl font-semibold">
                            {b.remaining}{' '}
                            <span className="text-sm font-normal text-(--o-muted)">
                                {t('of :n days left', { n: b.allowance })}
                            </span>
                        </p>
                        {b.note && <p className="mt-1 text-xs text-(--o-muted)">{t(b.note)}</p>}
                        {b.pay_percent < 100 && (
                            <p className="mt-1 text-xs text-(--o-muted)">
                                {b.pay_percent === 0
                                    ? t('Unpaid: taken off the salary')
                                    : t(':n% of the salary is paid', { n: b.pay_percent })}
                            </p>
                        )}
                        {b.cycle_years > 1 && (
                            <p className="mt-1 text-xs text-(--o-muted)">
                                {t('For a period of :n years', { n: b.cycle_years })}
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
            {team.length > 0 && (
                <Tabs
                    name={t('Leave')}
                    className="mb-4"
                    active={view}
                    onChange={setView}
                    items={[
                        { key: 'requests', label: 'Requests', icon: 'CalendarCheck' },
                        { key: 'team', label: 'Days left of everyone', icon: 'UsersThree' },
                        ...(manage ? [{ key: 'changes' as const, label: 'Changes by HR', icon: 'SlidersHorizontal' as const }] : []),
                    ]}
                />
            )}
            {view === 'requests' && (
                <>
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
                    { label: 'Proof', cell: (r) => <FileLinks files={r.attachments} /> },
                    {
                        label: 'Status',
                        cell: (r) => (
                            <>
                                <Status value={r.status} />
                                <Decision approvals={r.approvals} steps={r.approval_steps} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (r) =>
                            r.status === 'approved' &&
                            r.user_id !== user.id &&
                            can.includes('leave.approve') &&
                            r.ends_on.slice(0, 10) >= isoDate() ? (
                                <ActionButton
                                    href={`/office/leave/${r.id}/revoke`}
                                    icon="ArrowUUpLeft"
                                    confirm={t(
                                        'Take back this approved leave? The days return to the balance and the person is told.',
                                    )}
                                >
                                    {t('Take back')}
                                </ActionButton>
                            ) : (
                            r.status === 'pending' &&
                            (r.user_id === user.id ? (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit leave request')}
                                        fields={requestFields}
                                        initial={{
                                            leave_type_id: r.leave_type_id,
                                            starts_on: r.starts_on.slice(0, 10),
                                            ends_on: r.ends_on.slice(0, 10),
                                            reason: r.reason,
                                        }}
                                        action={`/office/leave/${r.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/leave/${r.id}/cancel`}
                                        icon="X"
                                    >
                                        {t('Cancel')}
                                    </ActionButton>
                                </span>
                            ) : (
                                can.includes('leave.approve') && (
                                    <DecideButtons item={`leave:${r.id}`}
                                        href={`/office/leave/${r.id}/decide`}
                                    />
                                )
                            ))),
                    },
                ]}
            />
            <Pagination page={requests} />
                </>
            )}
            {view === 'team' && (
                <DataTable
                    rows={team}
                    empty={t('Nobody here.')}
                    icon="UsersThree"
                    columns={[
                        { label: 'Employee', cell: (r) => <span className="font-medium">{r.name}</span> },
                        ...types.map((x) => ({
                            label: x.name,
                            className: 'text-right tabular-nums',
                            cell: (r: Props['team'][number]) => r.left[x.id],
                        })),
                    ]}
                />
            )}
            {view === 'changes' && (
                <>
                    <div className="mb-3">
                        <FormDialog
                            trigger={t('Change days of a person')}
                            icon="Plus"
                            variant="outline"
                            title={t('Change leave days')}
                            subtitle={t('For days carried over from last year or a correction. Use a minus to take days away.')}
                            fields={[
                                { name: 'user_id', label: 'Employee', type: 'select', options: users.filter((u) => u.id !== user.id) },
                                { name: 'leave_type_id', label: 'Type', type: 'select', options: types },
                                { name: 'year', label: 'Year', type: 'number', required: true, half: true },
                                { name: 'days', label: 'Days', type: 'number', required: true, half: true, placeholder: '5 / -2' },
                                { name: 'reason', label: 'Reason', required: true },
                            ]}
                            initial={{ year: new Date().getFullYear() }}
                            action="/office/leave-adjustments"
                        />
                    </div>
                    <DataTable
                        rows={adjustments}
                        empty={t('No changes yet.')}
                        icon="SlidersHorizontal"
                        columns={[
                            { label: 'Employee', cell: (a) => <span className="font-medium">{a.user.name}</span> },
                            { label: 'Type', cell: (a) => `${a.type.name}, ${a.year}` },
                            { label: 'Days', cell: (a) => (a.days > 0 ? `+${a.days}` : a.days) },
                            { label: 'Reason', cell: (a) => a.reason },
                            { label: 'Added by', cell: (a) => a.adder?.name ?? '–' },
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (a) => (
                                    <ActionButton
                                        href={`/office/leave-adjustments/${a.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Delete')}
                                        confirm={t('Remove this change? The days go back to what they were.')}
                                    />
                                ),
                            },
                        ]}
                    />
                </>
            )}
        </>
    );
}
