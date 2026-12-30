import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Board } from '@/components/office/board';
import { Segments, TagChip, sums } from '@/components/office/crm';
import type { SegmentBar } from '@/components/office/crm';
import { dealFields } from '@/components/office/deal-form';
import type { Deal, DealChoices, Stage } from '@/components/office/deal-form';
import { FormDialog } from '@/components/office/form';
import { LostDialog, SalesNav } from '@/components/office/sales';
import { Avatar, DataTable, PageHeader, StatTile, Status, Tabs, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/office';

type Props = DealChoices & { deals: Deal[]; cold: number[]; pipelines: Option[]; pipeline: number | null; stages: Stage[]; all: boolean; segments: SegmentBar };

export default function Deals(props: Props) {
    const { deals, cold, pipelines, pipeline, stages, all, segments, users } = props;
    const me = usePage().props.auth.user.id;
    const [view, setView] = useState<'board' | 'list'>('board');
    const [filter, setFilter] = useState({ text: '', owner: '' });
    const [losing, setLosing] = useState<Deal | null>(null);
    const query = usePage().url.split('?')[1];
    const chance = Object.fromEntries(stages.map((s) => [s.id, s.chance]));
    const shown = deals.filter((d) => `${d.title} ${d.client.name}`.toLowerCase().includes(filter.text.toLowerCase()) && (!filter.owner || String(d.owner_id ?? 'none') === filter.owner));
    const open = shown.filter((d) => d.status === 'open');
    const likely = open.map((d) => ({ currency: d.currency, value: Math.round((d.value * (chance[d.pipeline_stage_id] ?? 0)) / 100) }));
    const month = isoDate().slice(0, 7);
    const move = (deal: Deal, to: string, settle: () => void) => {
        if (to === 'lost') {
            setLosing(deal);

            return false;
        }

        router.post(`/office/deals/${deal.id}/move`, { to }, { preserveScroll: true, preserveState: true, onError: showErrors, onFinish: settle });

        return true;
    };
    const keep = { pipeline: pipelines.length > 1 ? pipeline : null, all: all ? 1 : null };

    return (
        <>
            <PageHeader title={t('Deals')} subtitle={t('Work that may be sold, from the first talk to yes or no')} icon="Target">
                {props.clients.length > 0 && (
                    <FormDialog trigger={t('Add deal')} icon="Plus" title={t('Add deal')} fields={dealFields(props)} initial={{ pipeline_stage_id: stages[0]?.id, owner_id: me, source: 'manual' }} action="/office/deals" />
                )}
            </PageHeader>
            <SalesNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Open deals')} value={open.length} icon="Target" />
                <StatTile name={t('Worth, if all are won')} value={sums(open) || '–'} icon="Coins" />
                <StatTile name={t('Likely, by stage')} value={sums(likely) || '–'} icon="ChartLineUp" />
                <StatTile name={t('Expected this month')} value={sums(open.filter((d) => d.expected_on?.startsWith(month))) || '–'} icon="CalendarCheck" />
            </div>
            {pipelines.length > 1 && (
                <nav className="tabs mb-4" aria-label={t('Pipeline')}>
                    {pipelines.map((p) => <Link key={p.id} href={`/office/deals?pipeline=${p.id}`} className="tab" aria-pressed={p.id === pipeline}>{p.name}</Link>)}
                </nav>
            )}
            <Segments bar={segments} url="/office/deals" keep={keep} />
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <Tabs name={t('View')} active={view} onChange={setView} items={[{ key: 'board', label: 'Board', icon: 'Kanban' }, { key: 'list', label: 'List', icon: 'ListChecks' }]} />
                <input type="search" className="form-input max-w-56" placeholder={t('Find a deal')} aria-label={t('Find a deal')} value={filter.text} onChange={(e) => setFilter({ ...filter, text: e.target.value })} />
                <select className="form-select w-auto!" aria-label={t('Responsible')} value={filter.owner} onChange={(e) => setFilter({ ...filter, owner: e.target.value })}>
                    <option value="">{t('Everybody')}</option>
                    <option value="none">{t('Nobody yet')}</option>
                    {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                </select>
                <span className="ml-auto flex flex-wrap items-center gap-3 text-xs font-medium text-(--o-primary-dark)">
                    <Link href={`/office/deals?${new URLSearchParams({ ...(keep.pipeline ? { pipeline: String(keep.pipeline) } : {}), ...(all ? {} : { all: '1' }) })}`} className="hover:underline">
                        {all ? t('Hide deals closed long ago') : t('Show all closed deals')}
                    </Link>
                    <a href={`/office/deals/export${query ? `?${query}` : ''}`} className="hover:underline">CSV</a>
                </span>
            </div>
            {view === 'board' ? (
                <Board
                    columns={[...stages.map((s) => ({ id: String(s.id), name: s.name, note: `${s.chance}%` })), { id: 'won', name: t('Won') }, { id: 'lost', name: t('Lost') }]}
                    items={shown}
                    columnOf={(d) => (d.status === 'open' ? String(d.pipeline_stage_id) : d.status)}
                    title={(d) => d.title}
                    sum={sums}
                    card={(d) => <Card deal={d} cold={cold.includes(d.id)} />}
                    onMove={move}
                />
            ) : (
                <DataTable
                    rows={shown}
                    empty={t('No deals found.')}
                    icon="Target"
                    columns={[
                        {
                            label: 'Deal',
                            cell: (d) => (
                                <Link href={`/office/deals/${d.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                    {d.title}
                                    <span className="block text-xs font-normal text-(--o-muted)">{d.client.name}</span>
                                </Link>
                            ),
                        },
                        { label: 'Stage', cell: (d) => (d.status === 'open' ? stages.find((s) => s.id === d.pipeline_stage_id)?.name : <Status value={d.status} />) },
                        { label: 'Value', className: 'text-right tabular-nums whitespace-nowrap', cell: (d) => (d.value ? formatMoney(d.value, d.currency) : '–') },
                        { label: 'Expected', cell: (d) => formatDate(d.status === 'open' ? d.expected_on : d.closed_at) },
                        { label: 'Next step', cell: (d) => (d.status === 'open' ? <NextStep due={d.next_due} /> : d.lost_reason ? label(d.lost_reason) : '–') },
                        { label: 'Responsible', cell: (d) => d.owner?.name ?? '–' },
                        { label: 'Tags', cell: (d) => <span className="flex max-w-52 flex-wrap gap-1">{d.tags.map((x) => <TagChip key={x.id} tag={x} />)}</span> },
                    ]}
                />
            )}
            <LostDialog deal lead={losing && { id: losing.id, name: losing.title }} reasons={props.reasons} onClose={() => setLosing(null)} />
        </>
    );
}

const NextStep = ({ due }: { due?: string | null }) =>
    due ? <span className={due < new Date().toISOString() ? 'text-(--o-danger)' : undefined}>{formatDate(due)}</span> : <span className="text-(--o-muted)">{t('Nothing planned')}</span>;

function Card({ deal: d, cold }: { deal: Deal; cold: boolean }) {
    return (
        <article className="rounded-xl border border-(--o-border) bg-white p-3.5">
            <Link href={`/office/deals/${d.id}`} draggable={false} className="font-medium break-words hover:text-(--o-primary)">{d.title}</Link>
            <p className="text-xs break-words text-(--o-muted)">{d.client.name}</p>
            {d.value > 0 && <p className="mt-2 font-semibold tabular-nums">{formatMoney(d.value, d.currency)}</p>}
            {d.tags.length > 0 && <div className="mt-2 flex flex-wrap gap-1">{d.tags.map((x) => <TagChip key={x.id} tag={x} />)}</div>}
            <div className="mt-2.5 flex flex-wrap items-center gap-2.5 text-xs text-(--o-muted)">
                {cold && <span className="inline-flex items-center gap-1 font-medium text-amber-700" title={t('Nobody has touched it for too long')}><Icon name="Hourglass" /> {t('Cold')}</span>}
                {d.status === 'open' && <span className="inline-flex items-center gap-1"><Icon name="Phone" /> <NextStep due={d.next_due} /></span>}
                {d.lost_reason && <span>{label(d.lost_reason)}</span>}
                {d.expected_on && d.status === 'open' && (
                    <span className={cn('inline-flex items-center gap-1', d.expected_on < isoDate() && 'text-(--o-danger)')} title={t('Expected to close on')}><Icon name="Target" /> {formatDate(d.expected_on).slice(0, -5)}</span>
                )}
                {!!d.quotations_count && <span className="inline-flex items-center gap-1" title={t('Quotations')}><Icon name="FileText" /> {d.quotations_count}</span>}
                {d.owner && <span className="ml-auto"><Avatar name={d.owner.name} size={26} /></span>}
            </div>
        </article>
    );
}
