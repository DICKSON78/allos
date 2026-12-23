import { usePage } from '@inertiajs/react';
import { AttendanceNav } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Paginated, Person } from '@/types/office';
import { correctionFields } from './index';

type Correction = {
    id: number;
    user_id: number;
    user: Person;
    date: string;
    in: string;
    out: string | null;
    reason: string;
    status: string;
    approvals: Approval[];
    approval_steps: ApprovalStep[];
};

export default function Corrections({
    corrections,
}: {
    corrections: Paginated<Correction>;
}) {
    const { user, can } = usePage().props.auth;

    return (
        <>
            <PageHeader
                title={t('Corrections')}
                subtitle={t('For days somebody forgot to check in or out')}
                icon="PencilSimple"
            >
                <FormDialog
                    trigger={t('Ask for a correction')}
                    icon="Plus"
                    title={t('Ask for a correction')}
                    fields={correctionFields()}
                    action="/office/attendance/corrections"
                    submit="Send request"
                />
            </PageHeader>
            <AttendanceNav />
            <DataTable
                rows={corrections.data}
                icon="PencilSimple"
                empty={t('No corrections.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (c) => (
                            <span className="font-medium">{c.user.name}</span>
                        ),
                    },
                    { label: 'Day', cell: (c) => formatDate(c.date) },
                    {
                        label: 'Right times',
                        cell: (c) =>
                            `${c.in.slice(0, 5)} – ${c.out?.slice(0, 5) ?? '?'}`,
                    },
                    { label: 'Reason', cell: (c) => c.reason },
                    {
                        label: 'Status',
                        cell: (c) => (
                            <>
                                <Status value={c.status} />
                                <Decision approvals={c.approvals} steps={c.approval_steps} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (c) =>
                            c.status === 'pending' &&
                            (c.user_id === user.id ? (
                                <ActionButton
                                    href={`/office/attendance/corrections/${c.id}/cancel`}
                                    icon="X"
                                >
                                    {t('Cancel')}
                                </ActionButton>
                            ) : (
                                can.includes('leave.approve') && (
                                    <DecideButtons item={`correction:${c.id}`}
                                        href={`/office/attendance/corrections/${c.id}/decide`}
                                    />
                                )
                            )),
                    },
                ]}
            />
            <Pagination page={corrections} />
        </>
    );
}
