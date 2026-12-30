import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { MailTabs } from '@/components/office/mail';
import { SalesNav } from '@/components/office/sales';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

export type Figures = Record<'people' | 'waiting' | 'sent' | 'bounced' | 'failed' | 'skipped' | 'clicked' | 'replied' | 'out', number>;
type Row = { id: number; name: string; subject: string; on: string; status: string; send_at: string | null; started_at: string | null; by: string | null; figures: Figures };

export const share = (n: number, of: number) => (of ? `${n} (${Math.round((n / of) * 100)}%)` : '–');

export default function Campaigns({ campaigns }: { campaigns: Paginated<Row> }) {
    return (
        <>
            <PageHeader title={t('Campaigns')} subtitle={t('One email to everybody who fits')} icon="Megaphone">
                <Link href="/office/crm/campaigns/create" className="btn-primary"><Icon name="Plus" size={16} /> {t('New campaign')}</Link>
            </PageHeader>
            <SalesNav />
            <MailTabs />
            <DataTable
                rows={campaigns.data}
                empty={t('No campaigns yet.')}
                icon="Megaphone"
                columns={[
                    { label: 'Campaign', cell: (c) => <Link href={`/office/crm/campaigns/${c.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{c.name}<span className="block text-xs font-normal text-(--o-muted)">{c.subject}</span></Link> },
                    { label: 'To', cell: (c) => t(c.on === 'lead' ? 'Leads' : 'Clients') },
                    { label: 'When', cell: (c) => formatDateTime(c.started_at ?? c.send_at) },
                    { label: 'Sent', className: 'tabular-nums', cell: (c) => (c.figures.people ? `${c.figures.sent} / ${c.figures.people}` : '–') },
                    { label: 'Opened a link', className: 'tabular-nums', cell: (c) => share(c.figures.clicked, c.figures.sent) },
                    { label: 'Answered', className: 'tabular-nums', cell: (c) => share(c.figures.replied, c.figures.sent) },
                    { label: 'By', cell: (c) => c.by ?? '–' },
                    { label: 'Status', cell: (c) => <Status value={c.status} /> },
                ]}
            />
            <Pagination page={campaigns} />
        </>
    );
}
