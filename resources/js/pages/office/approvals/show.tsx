import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import { DataTable, DecideButtons, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment } from '@/types/office';

type Step = { name: string; status: string; by: { name: string; job_title: string | null } | null; for: string | null; comment: string | null; at: string | null; signature: SignatureData | null; people: string[] };
type Props = {
    item: {
        type: string; id: number; label: string; url: string; status: string; requester: { name: string; job_title: string | null } | null; created_at: string;
        facts: Record<string, string>; lines: { text: string; quantity: string; amount: string }[]; files: Attachment[]; page: string | null;
    };
    steps: Step[];
    decide: { signature: boolean; seen: string } | null;
};

export default function ApprovalPage({ item, steps, decide }: Props) {
    const payroll = item.type === 'payroll';

    return (
        <>
            <PageHeader title={item.label} subtitle={[item.requester?.name, formatDateTime(item.created_at)].filter(Boolean).join(', ')} icon="CheckCircle" back="/office/approvals" badge={<Status value={item.status} />}>
                <a href={`${item.url}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} />PDF</a>
                {item.page && <Link href={item.page} className="btn-outline btn-xs">{t('Open its page')}</Link>}
                {decide && <DecideButtons href={`${item.url}/decide`} item={`${item.type}:${item.id}`} seen={decide.seen} />}
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_400px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Request')} icon="FileText">
                        <dl className="divide-y divide-(--o-border)">
                            {Object.entries(item.facts).map(([name, value]) => (
                                <div key={name} className="grid gap-1 py-2.5 sm:grid-cols-[180px_minmax(0,1fr)]">
                                    <dt className="text-(--o-muted)">{t(name)}</dt>
                                    <dd className="break-words whitespace-pre-line">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        {item.files.length > 0 && <div className="mt-3 grid justify-items-start gap-1.5"><FileLinks files={item.files} /></div>}
                    </Panel>
                    {item.lines.length > 0 && (
                        <DataTable
                            rows={item.lines.map((l, id) => ({ ...l, id }))}
                            empty=""
                            columns={[
                                { label: payroll ? 'Employee' : 'Item', cell: (l) => l.text },
                                { label: payroll ? 'Gross pay' : 'Quantity', className: 'text-right', cell: (l) => l.quantity },
                                { label: payroll ? 'Net pay' : 'Amount', className: 'text-right', cell: (l) => l.amount },
                            ]}
                        />
                    )}
                </div>
                <Panel title={t('Levels')} icon="ListChecks">
                    <ol className="grid gap-5">
                        {steps.map((s, i) => (
                            <li key={i} className="flex gap-3">
                                <span className={`grid size-7 shrink-0 place-items-center rounded-full text-xs font-semibold ${s.status === 'approved' ? 'bg-(--o-primary) text-white' : s.status === 'rejected' ? 'bg-(--o-danger) text-white' : 'bg-(--o-primary-light) text-(--o-primary-dark)'}`}>
                                    {s.status === 'approved' ? <Icon name="Check" size={14} /> : s.status === 'rejected' ? <Icon name="X" size={14} /> : i + 1}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{s.name}</p>
                                    {s.by ? (
                                        <>
                                            <p className="text-xs text-(--o-muted)">{[s.by.name, s.for && t('for :who', { who: s.for }), formatDateTime(s.at)].filter(Boolean).join(' · ')}</p>
                                            {s.comment && <p className="mt-1 break-words">{s.comment}</p>}
                                            {s.signature && <div className="mt-2"><SignatureView signature={s.signature} /></div>}
                                        </>
                                    ) : (
                                        <p className="text-xs text-(--o-muted)">{s.status === 'current' && item.status !== 'cancelled' ? t('Waits for :who', { who: s.people.slice(0, 4).join(', ') || '–' }) : t('Not reached')}</p>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ol>
                </Panel>
            </div>
        </>
    );
}
