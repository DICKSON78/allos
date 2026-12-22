import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FinanceNav, right } from '@/components/office/finance';
import { ActionButton, DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Person } from '@/types/office';

type Plan = { id: number; title: string; client: Person; repeats: string; next_on: string; ends_on: string | null; currency: string; total: number; email: boolean; active: boolean; invoices_count: number };

export default function Recurring({ plans, mail }: { plans: Plan[]; mail: boolean }) {
    return (
        <>
            <PageHeader title={t('Recurring invoices')} subtitle={t('The same invoice again and again, such as hosting or support')} icon="ArrowClockwise">
                <Link href="/office/recurring-invoices/create" className="btn-primary">
                    <Icon name="Plus" size={16} /> {t('New plan')}
                </Link>
            </PageHeader>
            <FinanceNav />
            {!mail && plans.some((p) => p.email && p.active) && (
                <p className="mb-5 flex items-center gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-3">
                    <Icon name="Warning" size={18} className="shrink-0 text-(--o-primary)" />
                    {t('Email is not set up yet, so these invoices stay drafts until you send them yourself.')}
                </p>
            )}
            <DataTable
                rows={plans}
                empty={t('No plans yet.')}
                icon="ArrowClockwise"
                columns={[
                    {
                        label: 'Plan',
                        cell: (p) => (
                            <>
                                <span className="font-medium">{p.title}</span>
                                <span className="block text-xs text-(--o-muted)">{p.client.name}</span>
                            </>
                        ),
                    },
                    { label: 'How often', cell: (p) => label(p.repeats) },
                    {
                        label: 'Next invoice',
                        cell: (p) => (
                            <>
                                {p.active ? formatDate(p.next_on) : '–'}
                                {p.ends_on && <span className="block text-xs text-(--o-muted)">{t('until :date', { date: formatDate(p.ends_on) })}</span>}
                            </>
                        ),
                    },
                    { label: 'Amount', className: right, cell: (p) => formatMoney(p.total, p.currency) },
                    { label: 'Then', cell: (p) => t(p.email ? 'Emailed to the client' : 'Kept as a draft') },
                    { label: 'Made', className: right, cell: (p) => p.invoices_count },
                    { label: 'Status', cell: (p) => <Status value={p.active ? 'active' : 'paused'} /> },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => (
                            <span className="inline-flex gap-1.5">
                                <Link href={`/office/recurring-invoices/${p.id}/edit`} className="btn-outline btn-xs" title={t('Edit')} aria-label={t('Edit')}>
                                    <Icon name="PencilSimple" size={14} />
                                </Link>
                                <ActionButton href={`/office/recurring-invoices/${p.id}/toggle`} icon={p.active ? 'Stop' : 'Play'} title={t(p.active ? 'Pause' : 'Start again')} />
                                <ActionButton href={`/office/recurring-invoices/${p.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this plan? Invoices made earlier stay.')} />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
