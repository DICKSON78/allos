import { Link } from '@inertiajs/react';
import { ApprovalsNav } from '@/components/office/approvals';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Row = { id: number; decision: string; comment: string | null; level: string | null; created_at: string; for: string | null; code: string | null; label: string; url: string | null };

export default function Decided({ approvals }: { approvals: Paginated<Row> }) {
    return (
        <>
            <PageHeader title={t('Decided by me')} subtitle={t('Your decisions and signatures')} icon="ListChecks" />
            <ApprovalsNav />
            <DataTable
                rows={approvals.data}
                icon="ListChecks"
                empty={t('You have not decided anything yet.')}
                columns={[
                    { label: 'Request', cell: (a) => (a.url ? <Link href={a.url} className="font-medium hover:underline">{a.label}</Link> : a.label) },
                    { label: 'Level', cell: (a) => <>{a.level ?? '–'}{a.for && <span className="block text-xs text-(--o-muted)">{t('for :who', { who: a.for })}</span>}</> },
                    { label: 'Decision', cell: (a) => <><Status value={a.decision} />{a.comment && <span className="block text-xs text-(--o-muted)">{a.comment}</span>}</> },
                    { label: 'When', cell: (a) => formatDateTime(a.created_at) },
                    { label: 'Signature', cell: (a) => (a.code ? <a href={`/verify/${a.code}`} target="_blank" rel="noopener" className="text-(--o-primary-dark) hover:underline">{t('Check')}</a> : '–') },
                ]}
            />
            <Pagination page={approvals} />
        </>
    );
}
