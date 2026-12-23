import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { ReceptionNav } from '@/components/office/reception';
import type { Visitor } from '@/components/office/reception';
import { DataTable, PageHeader, Pagination, Panel, StatTile } from '@/components/office/ui';
import { formatDateTime, formatMinutes, formatTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Filter = { from: string; to: string; search: string; host: number | null };
type Props = { filter: Filter; visits: Paginated<Visitor>; totals: { visits: number; people: number; minutes: number | null }; hosts: { id: number; name: string; total: number }[]; users: Option[] };

export default function Visits({ filter, visits, totals, hosts, users }: Props) {
    const [f, setF] = useState(filter);
    const params = { from: f.from, to: f.to, ...(f.search && { search: f.search }), ...(f.host && { host: String(f.host) }) };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/office/reception/visits', params, { preserveState: true });
    };
    const most = Math.max(1, ...hosts.map((h) => Number(h.total)));

    return (
        <>
            <PageHeader title={t('Visitor book')} subtitle={t('Everybody who came to the office')} icon="ListChecks">
                <a href={`/office/reception/visits/export?${new URLSearchParams(params)}`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> {t('Export CSV')}</a>
            </PageHeader>
            <ReceptionNav />
            <form onSubmit={submit} className="mb-5 flex flex-wrap items-end gap-2.5">
                <label><span className="form-label block">{t('From')}</span><input type="date" required className="form-input" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} /></label>
                <label><span className="form-label block">{t('To')}</span><input type="date" required className="form-input" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} /></label>
                <label>
                    <span className="form-label block">{t('Visiting')}</span>
                    <select className="form-select" value={f.host ?? ''} onChange={(e) => setF({ ...f, host: Number(e.target.value) || null })}>
                        <option value="">{t('Everybody')}</option>
                        {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                    </select>
                </label>
                <label><span className="form-label block">{t('Name, phone or vehicle')}</span><input type="search" className="form-input" value={f.search} onChange={(e) => setF({ ...f, search: e.target.value })} /></label>
                <button type="submit" className="btn-primary">{t('Show')}</button>
            </form>
            <div className="mb-5 grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                    <StatTile name={t('Visits')} value={totals.visits} icon="IdentificationCard" />
                    <StatTile name={t('People')} value={totals.people} icon="Users" />
                    <StatTile name={t('Average stay')} value={totals.minutes === null ? '–' : `${formatMinutes(totals.minutes)} h`} icon="Clock" />
                </div>
                {hosts.length > 0 && (
                    <Panel title={t('Most visited')} icon="ChartBar">
                        <ul className="space-y-2.5">
                            {hosts.map((h) => (
                                <li key={h.id}>
                                    <span className="flex justify-between gap-3 text-[13px]"><span>{h.name}</span><strong className="font-medium tabular-nums">{h.total}</strong></span>
                                    <span className="mt-1 block h-1.5 rounded-full bg-(--o-tint)"><span className="block h-full rounded-full bg-(--o-primary)" style={{ width: `${(Number(h.total) / most) * 100}%` }} /></span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </div>
            <DataTable
                rows={visits.data}
                empty={t('No visits in this time.')}
                icon="IdentificationCard"
                columns={[
                    { label: 'Visitor', cell: (v) => <><span className="font-medium">{v.name}</span>{v.people > 1 && ` +${v.people - 1}`}<span className="block text-xs text-(--o-muted)">{[v.organization, v.phone].filter(Boolean).join(' · ')}</span></> },
                    { label: 'Visiting', cell: (v) => <>{v.host?.name ?? '–'}<span className="block text-xs text-(--o-muted)">{v.purpose}</span></> },
                    { label: 'Badge', cell: (v) => v.badge ?? '–' },
                    { label: 'Identity', cell: (v) => (v.id_type ? <>{label(v.id_type)}<span className="block text-xs text-(--o-muted)">{v.id_number}</span></> : '–') },
                    { label: 'Brought', cell: (v) => [v.vehicle, v.items].filter(Boolean).join(', ') || '–' },
                    { label: 'In', cell: (v) => <>{formatDateTime(v.checked_in_at)}<span className="block text-xs text-(--o-muted)">{v.received_by?.name}</span></> },
                    { label: 'Out', cell: (v) => (v.checked_out_at ? formatTime(v.checked_out_at) : <span className="badge badge-warning">{t('Still here')}</span>) },
                ]}
            />
            <Pagination page={visits} />
        </>
    );
}
