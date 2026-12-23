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
    Status,
} from '@/components/office/ui';
import { formatDate, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Paginated, Person } from '@/types/office';

type Entry = {
    id: number;
    user_id: number;
    user: Person;
    worked_on: string;
    minutes: number;
    kind: string;
    reason: string;
    status: string;
    paid_in: string | null;
    approvals: Approval[];
    approval_steps: ApprovalStep[];
};

export default function Overtime({
    entries,
    kinds,
}: {
    entries: Paginated<Entry>;
    kinds: string[];
}) {
    const { user, can } = usePage().props.auth;
    const fields: FieldDef[] = [
        {
            name: 'worked_on',
            label: 'Date',
            type: 'date',
            required: true,
            half: true,
            max: isoDate(),
        },
        {
            name: 'hours',
            label: 'Hours',
            type: 'number',
            step: '0.25',
            min: '0.25',
            max: '24',
            required: true,
            half: true,
        },
        {
            name: 'kind',
            label: 'When',
            type: 'select',
            options: kinds.map((k) => ({
                id: k,
                name: t(
                    k === 'normal'
                        ? 'After normal working hours'
                        : k === 'rest_day'
                          ? 'On a rest day or public holiday'
                          : 'At night',
                ),
            })),
        },
        {
            name: 'reason',
            label: 'What was done',
            required: true,
        },
    ];

    return (
        <>
            <PageHeader
                title={t('Overtime')}
                subtitle={t('Approved hours are paid with the next payroll')}
                icon="Timer"
            >
                <FormDialog
                    trigger={t('Add overtime')}
                    icon="Plus"
                    title={t('Add overtime')}
                    fields={fields}
                    initial={{ worked_on: isoDate() }}
                    action="/office/overtime"
                    submit="Send for approval"
                />
            </PageHeader>
            <DataTable
                rows={entries.data}
                icon="Timer"
                empty={t('No overtime yet.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (e) => (
                            <span className="font-medium">{e.user.name}</span>
                        ),
                    },
                    { label: 'Date', cell: (e) => formatDate(e.worked_on) },
                    {
                        label: 'Hours',
                        cell: (e) => (
                            <>
                                {e.minutes / 60}
                                <p className="text-xs text-(--o-muted)">
                                    {label(e.kind)}
                                </p>
                            </>
                        ),
                    },
                    { label: 'Work', cell: (e) => e.reason },
                    {
                        label: 'Status',
                        cell: (e) => (
                            <>
                                <Status value={e.paid_in ? 'paid' : e.status} />
                                {e.paid_in && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {formatMonth(e.paid_in)}
                                    </p>
                                )}
                                <Decision approvals={e.approvals} steps={e.approval_steps} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (e) =>
                            e.status === 'pending' &&
                            (e.user_id === user.id ? (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit overtime')}
                                        fields={fields}
                                        initial={{
                                            worked_on: e.worked_on,
                                            hours: e.minutes / 60,
                                            kind: e.kind,
                                            reason: e.reason,
                                        }}
                                        action={`/office/overtime/${e.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/overtime/${e.id}/cancel`}
                                        icon="X"
                                    >
                                        {t('Cancel')}
                                    </ActionButton>
                                </span>
                            ) : (
                                can.includes('leave.approve') && (
                                    <DecideButtons item={`overtime:${e.id}`}
                                        href={`/office/overtime/${e.id}/decide`}
                                    />
                                )
                            )),
                    },
                ]}
            />
            <Pagination page={entries} />
        </>
    );
}
