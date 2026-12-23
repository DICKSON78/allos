import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FormDialog } from '@/components/office/form';
import { ReceptionNav, parcelFields } from '@/components/office/reception';
import type { Parcel } from '@/components/office/reception';
import { ActionButton, DataTable, PageHeader, Pagination } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Filter = { direction: string; open: boolean; search: string };
type Props = { parcels: Paginated<Parcel>; filter: Filter; kinds: string[]; users: Option[] };

export default function Parcels({ parcels, filter, kinds, users }: Props) {
    const [search, setSearch] = useState(filter.search);
    const go = (change: Partial<Filter>) => {
        const f = { ...filter, search, ...change };
        router.get('/office/reception/parcels', { ...(f.direction && { direction: f.direction }), ...(f.open && { open: 1 }), ...(f.search && { search: f.search }) }, { preserveState: true });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        go({});
    };

    return (
        <>
            <PageHeader title={t('Letters and parcels')} subtitle={t('What came in for colleagues, and what goes out')} icon="Package">
                <FormDialog trigger={t('Going out')} icon="Truck" variant="outline" title={t('Something goes out')} fields={parcelFields('out', kinds, users)} extra={{ direction: 'out' }} action="/office/reception/parcels" />
                <FormDialog trigger={t('Came in')} icon="Plus" title={t('Something came in')} subtitle={t('The colleague is told at once.')} fields={parcelFields('in', kinds, users)} extra={{ direction: 'in' }} action="/office/reception/parcels" />
            </PageHeader>
            <ReceptionNav />
            <form onSubmit={submit} className="mb-4 flex flex-wrap items-center gap-2.5">
                <select className="form-select w-auto!" aria-label={t('Direction')} value={filter.direction} onChange={(e) => go({ direction: e.target.value })}>
                    <option value="">{t('In and out')}</option>
                    <option value="in">{t('Came in')}</option>
                    <option value="out">{t('Going out')}</option>
                </select>
                <input type="search" className="form-input max-w-56" placeholder={t('Name or tracking number')} aria-label={t('Search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                <label className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={filter.open} onChange={(e) => go({ open: e.target.checked })} /> {t('Only waiting')}</label>
            </form>
            <DataTable
                rows={parcels.data}
                empty={t('Nothing here.')}
                icon="Package"
                columns={[
                    { label: 'What', cell: (p) => <><span className="font-medium">{label(p.kind)}</span><span className="block text-xs text-(--o-muted)">{p.description}</span></> },
                    { label: 'Direction', cell: (p) => <span className={`badge badge-${p.direction === 'in' ? 'info' : 'gray'}`}>{p.direction === 'in' ? t('In') : t('Out')}</span> },
                    { label: 'From / to', cell: (p) => <>{p.outside}<span className="block text-xs text-(--o-muted)">{[p.courier, p.tracking].filter(Boolean).join(' · ')}</span></> },
                    { label: 'Colleague', cell: (p) => <>{p.user?.name ?? t('The office')}<span className="block text-xs text-(--o-muted)">{p.place}</span></> },
                    { label: 'Logged', cell: (p) => formatDateTime(p.created_at) },
                    {
                        label: 'Status',
                        cell: (p) => (p.done_at ? <><span className="badge badge-success">{p.direction === 'in' ? t('Collected') : t('Sent')}</span><span className="block text-xs text-(--o-muted)">{[p.done_name, formatDateTime(p.done_at)].filter(Boolean).join(', ')}</span></> : <span className="badge badge-warning">{t('Waiting')}</span>),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => (
                            <span className="inline-flex gap-1.5">
                                {!p.done_at && (
                                    <FormDialog
                                        trigger={p.direction === 'in' ? t('Hand over') : t('Sent')}
                                        icon="Check"
                                        small
                                        title={p.direction === 'in' ? t('Hand over') : t('Given to the courier')}
                                        fields={[{ name: 'name', label: p.direction === 'in' ? 'Who collects it?' : 'Who took it?' }]}
                                        initial={{ name: p.direction === 'in' ? (p.user?.name ?? '') : (p.courier ?? '') }}
                                        action={`/office/reception/parcels/${p.id}/done`}
                                    />
                                )}
                                <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit')} fields={parcelFields(p.direction, kinds, users)} initial={{ kind: p.kind, user_id: p.user_id, outside: p.outside, courier: p.courier, tracking: p.tracking, place: p.place, description: p.description }} action={`/office/reception/parcels/${p.id}`} method="put" />
                                <ActionButton href={`/office/reception/parcels/${p.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this entry?')} />
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={parcels} />
        </>
    );
}
