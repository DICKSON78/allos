import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { CurrencyTabs, FinanceNav, right } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { DataTable, PageHeader, StatTile, Tabs } from '@/components/office/ui';
import { formatMoney, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';

type Bucket = 'not_due' | 'd30' | 'd60' | 'd90' | 'older' | 'credit';
type Row = { id: number; name: string; email: string | null; count: number; total: number } & Record<Bucket, number>;

const buckets: [Bucket, string][] = [
    ['not_due', 'Not due yet'],
    ['d30', '1 to 30 days late'],
    ['d60', '31 to 60'],
    ['d90', '61 to 90'],
    ['older', 'Over 90'],
    ['credit', 'Paid too much'],
];

const period: FieldDef[] = [
    { name: 'from', label: 'From', type: 'date', required: true, half: true },
    { name: 'to', label: 'To', type: 'date', required: true, half: true },
];

/** The account of one client as a PDF, to download or to email. */
export function StatementButtons({ client, currency }: { client: { id: number; email: string | null }; currency: string }) {
    const manage = usePage().props.auth.can.includes('finance.manage');
    const from = `${isoDate().slice(0, 4)}-01-01`;

    return (
        <span className="inline-flex gap-1.5">
            <a href={`/office/clients/${client.id}/statement?currency=${currency}`} className="btn-outline btn-xs">
                <Icon name="DownloadSimple" size={14} /> {t('Statement')}
            </a>
            {manage && (
                <FormDialog
                    icon="EnvelopeSimple"
                    small
                    variant="outline"
                    triggerTitle={t('Email the statement')}
                    title={t('Email the statement')}
                    fields={[{ name: 'to_email', label: 'Send to', type: 'email', required: true }, ...period, { name: 'message', label: 'Message', type: 'textarea', rows: 3, hint: 'Leave empty for a standard message.' }]}
                    initial={{ to_email: client.email, from, to: isoDate() }}
                    extra={{ currency }}
                    action={`/office/clients/${client.id}/statement`}
                    submit="Send"
                />
            )}
        </span>
    );
}

export default function Ageing({ currency, currencies, clients, suppliers }: { currency: string; currencies: string[]; clients: Row[]; suppliers: Row[] }) {
    const { can } = usePage().props.auth;
    const [side, setSide] = useState<'clients' | 'suppliers'>('clients');
    const rows = side === 'clients' ? clients : suppliers;
    const money = (n: number) => formatMoney(n, currency);
    const sum = (k: Bucket | 'total') => rows.reduce((n, r) => n + r[k], 0);
    const opens = can.includes(side === 'clients' ? 'crm.manage' : 'finance.manage');

    return (
        <>
            <PageHeader title={t('Who owes')} subtitle={t('Open invoices and bills by how late they are')} icon="Hourglass">
                <CurrencyTabs currencies={currencies} current={currency} href={(c) => `/office/ageing?currency=${c}`} />
                <a href={`/office/ageing/export?side=${side}&currency=${currency}`} className="btn-outline btn-xs">
                    <Icon name="DownloadSimple" size={14} /> CSV
                </a>
            </PageHeader>
            <FinanceNav />
            <Tabs
                name={t('Side')}
                className="mb-5"
                active={side}
                onChange={setSide}
                items={[
                    { key: 'clients', label: 'Clients owe us', icon: 'Invoice' },
                    { key: 'suppliers', label: 'We owe suppliers', icon: 'Receipt' },
                ]}
            />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Total')} value={money(sum('total'))} icon="Coins" />
                <StatTile name={t('Not due yet')} value={money(sum('not_due'))} icon="CalendarCheck" />
                <StatTile name={t('Late')} value={money(sum('d30') + sum('d60') + sum('d90') + sum('older'))} icon="Hourglass" />
                <StatTile name={t('Late by more than 90 days')} value={money(sum('older'))} icon="Warning" />
            </div>
            <DataTable
                rows={rows}
                empty={t(side === 'clients' ? 'No client owes anything.' : 'Nothing to pay.')}
                icon="Hourglass"
                columns={[
                    {
                        label: 'Name',
                        cell: (r) => (
                            <>
                                {opens ? (
                                    <Link href={`/office/${side}/${r.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                        {r.name}
                                    </Link>
                                ) : (
                                    <span className="font-medium">{r.name}</span>
                                )}
                                <span className="block text-xs text-(--o-muted)">{t(':n open', { n: r.count })}</span>
                            </>
                        ),
                    },
                    ...buckets.filter(([k]) => k !== 'credit' || sum('credit') !== 0).map(([k, name]) => ({ label: name, className: right, cell: (r: Row) => (r[k] ? <span className={k === 'older' ? 'font-medium text-(--o-danger)' : ''}>{money(r[k])}</span> : '–') })),
                    { label: 'Total', className: right, cell: (r) => <strong>{money(r.total)}</strong> },
                    ...(side === 'clients' ? [{ label: 'Actions', className: 'text-right', cell: (r: Row) => <StatementButtons client={r} currency={currency} /> }] : []),
                ]}
            />
        </>
    );
}
