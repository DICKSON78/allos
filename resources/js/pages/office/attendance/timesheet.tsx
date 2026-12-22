import { usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { signatureField } from '@/components/office/attendance';
import type { Day, Totals } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import { PageHeader, Panel, StatTile, Status } from '@/components/office/ui';
import { formatMinutes, formatMonth } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Person } from '@/types/office';
import { DayTable } from './index';

type Props = {
    timesheet: {
        id: number;
        user_id: number;
        user: Person & { job_title: string | null };
        month: string;
        status: string;
        comment: string | null;
        content: { days: Day[]; totals: Totals };
        signatures: SignatureData[];
        intact: boolean;
    };
};

export default function Timesheet({ timesheet: s }: Props) {
    const { user, can } = usePage().props.auth;
    const decide = can.includes('leave.approve') && s.user_id !== user.id;
    const url = `/office/timesheets/${s.id}`;
    const { totals } = s.content;
    const by = (purpose: string) =>
        s.signatures.find((x) => x.purpose === purpose);

    return (
        <>
            <PageHeader
                title={s.user.name}
                subtitle={`${t('Timesheet')}, ${formatMonth(s.month)}`}
                icon="FileText"
                back="/office/timesheets"
                badge={<Status value={s.status} />}
            >
                <a href={`${url}/pdf`} className="btn-outline">
                    <Icon name="DownloadSimple" size={16} />
                    PDF
                </a>
                {decide && s.status !== 'returned' && (
                    <FormDialog
                        trigger={t('Return')}
                        icon="ArrowUUpLeft"
                        variant="outline"
                        title={t('Return this timesheet')}
                        subtitle={t(
                            'The month opens again, and the employee signs it once more after the correction.',
                        )}
                        fields={[
                            {
                                name: 'comment',
                                label: 'What must be corrected?',
                                type: 'textarea',
                                rows: 3,
                                required: true,
                            },
                        ]}
                        action={`${url}/return`}
                        submit="Return"
                    />
                )}
                {decide && s.status === 'submitted' && (
                    <FormDialog
                        trigger={t('Approve and sign')}
                        icon="Check"
                        title={t('Approve and sign')}
                        fields={[signatureField]}
                        action={`${url}/approve`}
                        submit="Approve"
                    />
                )}
            </PageHeader>
            {s.comment && (
                <p className="mb-5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    {s.comment}
                </p>
            )}
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    name={t('Days present')}
                    value={totals.present}
                    icon="CheckCircle"
                />
                <StatTile
                    name={t('Hours worked')}
                    value={formatMinutes(totals.worked)}
                    icon="Clock"
                />
                <StatTile
                    name={t('Days late')}
                    value={totals.late_days}
                    icon="Hourglass"
                />
                <StatTile
                    name={t('Absent without leave')}
                    value={totals.absent}
                    icon="WarningCircle"
                />
            </div>
            <Panel
                title={t('Signatures')}
                icon="PencilSimple"
                className="mb-5"
                actions={
                    s.signatures.length > 0 && (
                        <span
                            className={`badge badge-${s.intact ? 'success' : 'danger'}`}
                        >
                            {t(
                                s.intact
                                    ? 'Unchanged since signing'
                                    : 'Changed after signing',
                            )}
                        </span>
                    )
                }
            >
                <div className="grid gap-8 sm:grid-cols-2">
                    <SignatureView
                        title={t('Employee')}
                        signature={by('employee')}
                    />
                    <SignatureView
                        title={t('Approved by')}
                        signature={by('manager')}
                    />
                </div>
            </Panel>
            <DayTable days={s.content.days} />
        </>
    );
}
