import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { ContractNav, ContractTable } from '@/components/office/contracts';
import type { ContractRow } from '@/components/office/contracts';
import { named } from '@/components/office/finance';
import { PageHeader, Pagination, StatTile } from '@/components/office/ui';
import { formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Filter = { status: string | null; type: string | null; client: number | null; search: string | null };
type Props = {
    contracts: Paginated<ContractRow>;
    filter: Filter;
    statuses: string[];
    types: string[];
    clients: Option[];
    stats: { active: number; ending: number; waiting: number; value: Record<string, number> };
};

export default function Contracts({ contracts, filter, statuses, types, clients, stats }: Props) {
    const manage = usePage().props.auth.can.includes('crm.manage');
    const [search, setSearch] = useState(filter.search ?? '');
    const query = (f: Partial<Filter>) => Object.fromEntries(Object.entries({ ...filter, search, ...f }).filter(([, v]) => v)) as Record<string, string>;
    const go = (f: Partial<Filter>) => router.get('/office/contracts', query(f), { preserveState: true, preserveScroll: true });
    const choice = (name: 'status' | 'type' | 'client', all: string, options: Option[]) => (
        <select className="form-select max-w-48" aria-label={t(all)} value={filter[name] ?? ''} onChange={(e) => go({ [name]: e.target.value || null })}>
            <option value="">{t(all)}</option>
            {options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
    );
    const values = Object.entries(stats.value).filter(([, v]) => v > 0);

    return (
        <>
            <PageHeader title={t('Contracts')} subtitle={t('Agreements with clients, their signatures and when they end')} icon="Signature">
                <a href={`/office/contracts/export?${new URLSearchParams(query({}))}`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> CSV</a>
                {manage && <Link href="/office/contracts/create" className="btn-primary"><Icon name="Plus" size={16} /> {t('New contract')}</Link>}
            </PageHeader>
            <ContractNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile name={t('Active contracts')} value={stats.active} icon="CheckCircle" href="/office/contracts?status=active" />
                <StatTile name={t('End within 90 days')} value={stats.ending} icon="Hourglass" href="/office/contracts?status=ending" />
                <StatTile name={t('Wait for an answer')} value={stats.waiting} icon="PenNib" />
                <StatTile name={t('Value of active contracts')} value={values.map(([c, v]) => formatMoney(v, c)).join(' + ') || '–'} icon="Money" />
            </div>
            <form className="mb-4 flex flex-wrap items-center gap-2.5" onSubmit={(e: FormEvent) => { e.preventDefault(); go({}); }}>
                <input type="search" className="form-input max-w-64" placeholder={t('Number, title or client')} aria-label={t('Search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                {choice('status', 'Every status', named(statuses))}
                {choice('type', 'Every type', named(types))}
                {choice('client', 'Every client', clients)}
                <button type="submit" className="btn-outline">{t('Search')}</button>
            </form>
            <ContractTable contracts={contracts.data} empty={t('No contracts here.')} />
            <Pagination page={contracts} />
        </>
    );
}
