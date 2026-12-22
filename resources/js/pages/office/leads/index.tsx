import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    TouchSensor,
    closestCorners,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { LostDialog, SalesNav, leadFields } from '@/components/office/sales';
import type { Lead, LeadChoices } from '@/components/office/sales';
import { Avatar, DataTable, PageHeader, StatTile, Status, Tabs, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Props = LeadChoices & { leads: Lead[]; all: boolean };

const title = (l: Lead) => l.organization || l.name;
const tzs = (n: number) => formatMoney(n, 'TZS');

export default function Leads(props: Props) {
    const { leads, all, statuses, chance, users, sources, reasons } = props;
    const [view, setView] = useState<'board' | 'list'>('board');
    const [filter, setFilter] = useState({ text: '', owner: '', source: '' });
    const shown = leads.filter(
        (l) =>
            [l.name, l.organization, l.email, l.phone, l.service]
                .join(' ')
                .toLowerCase()
                .includes(filter.text.toLowerCase()) &&
            (!filter.owner || String(l.owner_id ?? 'none') === filter.owner) &&
            (!filter.source || l.source === filter.source),
    );
    const open = shown.filter((l) => l.status in chance);
    const total = open.reduce((n, l) => n + l.value, 0);
    const forecast = open.reduce((n, l) => n + (l.value * chance[l.status]) / 100, 0);
    const waiting = open.filter((l) => !l.next_due).length;
    const late = open.filter((l) => l.next_due && l.next_due < new Date().toISOString()).length;

    return (
        <>
            <PageHeader
                title={t('Leads')}
                subtitle={t('People who may become clients, including website enquiries')}
                icon="Funnel"
            >
                <FormDialog
                    trigger={t('Import')}
                    icon="UploadSimple"
                    variant="outline"
                    title={t('Import leads')}
                    subtitle={t('Upload a CSV file with at least the columns name and email. If one line is wrong, nothing is added.')}
                    fields={[{ name: 'file', label: 'CSV file', type: 'file', required: true }]}
                    action="/office/leads/import"
                    submit="Import"
                />
                <FormDialog
                    trigger={t('Add lead')}
                    icon="Plus"
                    title={t('Add lead')}
                    fields={leadFields(props)}
                    action="/office/leads"
                />
            </PageHeader>
            <SalesNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Open leads')} value={open.length} icon="Funnel" />
                <StatTile name={t('Worth, if all are won')} value={short(total)} icon="Coins" />
                <StatTile name={t('Likely, by status')} value={short(forecast)} icon="ChartLineUp" />
                <StatTile
                    name={t('Late or without a next step')}
                    value={late + waiting}
                    icon="Warning"
                    href="/office/follow-ups"
                />
            </div>
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <Tabs
                    name={t('View')}
                    active={view}
                    onChange={setView}
                    items={[
                        { key: 'board', label: 'Board', icon: 'Kanban' },
                        { key: 'list', label: 'List', icon: 'ListChecks' },
                    ]}
                />
                <input
                    type="search"
                    className="form-input max-w-56"
                    placeholder={t('Find a lead')}
                    aria-label={t('Find a lead')}
                    value={filter.text}
                    onChange={(e) => setFilter({ ...filter, text: e.target.value })}
                />
                <select
                    className="form-select w-auto!"
                    aria-label={t('Responsible')}
                    value={filter.owner}
                    onChange={(e) => setFilter({ ...filter, owner: e.target.value })}
                >
                    <option value="">{t('Everybody')}</option>
                    <option value="none">{t('Nobody yet')}</option>
                    {users.map((u) => (
                        <option key={u.id} value={u.id}>{u.name}</option>
                    ))}
                </select>
                <select
                    className="form-select w-auto!"
                    aria-label={t('Source')}
                    value={filter.source}
                    onChange={(e) => setFilter({ ...filter, source: e.target.value })}
                >
                    <option value="">{t('All sources')}</option>
                    {sources.map((s) => (
                        <option key={s} value={s}>{label(s)}</option>
                    ))}
                </select>
                <span className="ml-auto flex flex-wrap items-center gap-3 text-xs font-medium text-(--o-primary-dark)">
                    <Link href={all ? '/office/leads' : '/office/leads?all=1'} className="hover:underline">
                        {all ? t('Hide leads closed long ago') : t('Show all closed leads')}
                    </Link>
                    <a href="/office/leads/import-template" className="hover:underline">{t('Import template')}</a>
                    <a href="/office/leads/export" className="hover:underline">CSV</a>
                </span>
            </div>
            {view === 'board' ? (
                <LeadBoard leads={shown} statuses={statuses} reasons={reasons} />
            ) : (
                <DataTable
                    rows={shown}
                    empty={t('No leads found.')}
                    icon="Funnel"
                    columns={[
                        {
                            label: 'Lead',
                            cell: (l) => (
                                <Link href={`/office/leads/${l.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                                    {title(l)}
                                    <span className="block text-xs font-normal text-(--o-muted)">{l.organization ? l.name : l.email}</span>
                                </Link>
                            ),
                        },
                        { label: 'Interested in', cell: (l) => l.service ?? '–' },
                        { label: 'Source', cell: (l) => label(l.source) },
                        { label: 'Responsible', cell: (l) => l.owner?.name ?? '–' },
                        { label: 'Next step', cell: (l) => <NextStep lead={l} /> },
                        { label: 'Value', className: 'text-right tabular-nums whitespace-nowrap', cell: (l) => (l.value ? tzs(l.value) : '–') },
                        { label: 'Status', cell: (l) => <Status value={l.status} /> },
                    ]}
                />
            )}
        </>
    );
}

/** 12,500,000 -> "TZS 12.5M", so it fits a tile. */
const short = (n: number) =>
    n >= 1_000_000 ? `TZS ${(n / 1_000_000).toLocaleString('en-US', { maximumFractionDigits: 1 })}M` : tzs(Math.round(n));

function NextStep({ lead: l }: { lead: Lead }) {
    if (l.closed_at) {
        return l.lost_reason ? label(l.lost_reason) : '–';
    }

    return l.next_due ? (
        <span className={l.next_due < new Date().toISOString() ? 'text-(--o-danger)' : undefined}>
            {formatDate(l.next_due)}
        </span>
    ) : (
        <span className="text-(--o-muted)">{t('Nothing planned')}</span>
    );
}

function LeadBoard({ leads: saved, statuses, reasons }: { leads: Lead[]; statuses: string[]; reasons: string[] }) {
    // While a move is being saved, show it straight away.
    const [draft, setDraft] = useState<Lead[] | null>(null);
    const [dragging, setDragging] = useState<Lead | null>(null);
    const [losing, setLosing] = useState<Lead | null>(null);
    const leads = draft ?? saved;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 6 } }),
        useSensor(KeyboardSensor),
    );
    const drop = ({ active, over }: DragEndEvent) => {
        setDragging(null);
        const lead = leads.find((l) => l.id === active.id);
        const status = over && String(over.id);

        if (!lead || !status || status === lead.status) {
            return;
        }

        if (status === 'lost') {
            setLosing(lead);

            return;
        }

        setDraft(leads.map((l) => (l.id === lead.id ? { ...l, status } : l)));
        router.post(
            `/office/leads/${lead.id}/move`,
            { status },
            { preserveScroll: true, preserveState: true, onError: showErrors, onFinish: () => setDraft(null) },
        );
    };

    return (
        <>
            <DndContext
                sensors={sensors}
                collisionDetection={closestCorners}
                onDragStart={({ active }) => setDragging(leads.find((l) => l.id === active.id) ?? null)}
                onDragCancel={() => setDragging(null)}
                onDragEnd={drop}
            >
                <div className="-mx-1 flex gap-4 overflow-x-auto px-1 pb-4">
                    {statuses.map((status) => {
                        const items = leads.filter((l) => l.status === status);

                        return (
                            <Column key={status} id={status} count={items.length} total={items.reduce((n, l) => n + l.value, 0)}>
                                {items.map((l) => (
                                    <DraggableCard key={l.id} lead={l} />
                                ))}
                            </Column>
                        );
                    })}
                </div>
                <DragOverlay>{dragging && <Card lead={dragging} lifted />}</DragOverlay>
            </DndContext>
            <LostDialog
                lead={losing && { id: losing.id, name: title(losing) }}
                reasons={reasons}
                onClose={() => setLosing(null)}
            />
        </>
    );
}

function Column({ id, count, total, children }: { id: string; count: number; total: number; children: ReactNode }) {
    const { setNodeRef, isOver } = useDroppable({ id });

    return (
        <section
            ref={setNodeRef}
            aria-label={label(id)}
            className={cn('min-h-64 w-72 shrink-0 rounded-2xl border border-transparent bg-[#e9eff7] p-3', isOver && 'border-(--o-primary)')}
        >
            <h2 className="mb-3 flex items-center justify-between gap-2 px-1 text-[13px] font-semibold">
                <span>
                    {label(id)}
                    {total > 0 && <span className="ml-1.5 font-normal text-(--o-muted)">{short(total)}</span>}
                </span>
                <span className="rounded-full bg-white px-2 py-0.5 text-xs text-(--o-muted)">{count}</span>
            </h2>
            <div className="space-y-2.5">{children}</div>
        </section>
    );
}

function DraggableCard({ lead }: { lead: Lead }) {
    const drag = useDraggable({ id: lead.id });

    return (
        <div
            ref={drag.setNodeRef}
            {...drag.listeners}
            {...drag.attributes}
            role="group"
            aria-label={title(lead)}
            className={cn('rounded-xl focus-visible:outline-2 focus-visible:outline-(--o-primary)', drag.isDragging && 'opacity-30')}
        >
            <Card lead={lead} />
        </div>
    );
}

function Card({ lead: l, lifted }: { lead: Lead; lifted?: boolean }) {
    return (
        <article className={cn('rounded-xl border border-(--o-border) bg-white p-3.5', lifted && 'rotate-2 shadow-xl')}>
            <Link href={`/office/leads/${l.id}`} draggable={false} className="font-medium break-words hover:text-(--o-primary)">
                {title(l)}
            </Link>
            <p className="text-xs break-words text-(--o-muted)">
                {[l.organization && l.name, l.service].filter(Boolean).join(' · ') || l.email}
            </p>
            {l.value > 0 && <p className="mt-2 font-semibold tabular-nums">{tzs(l.value)}</p>}
            <div className="mt-2.5 flex flex-wrap items-center gap-2.5 text-xs text-(--o-muted)">
                {!l.closed_at && (
                    <span className="inline-flex items-center gap-1">
                        <Icon name="Phone" /> <NextStep lead={l} />
                    </span>
                )}
                {l.lost_reason && <span>{label(l.lost_reason)}</span>}
                {l.expected_on && !l.closed_at && (
                    <span className={cn('inline-flex items-center gap-1', l.expected_on < isoDate() && 'text-(--o-danger)')} title={t('Expected to close on')}>
                        <Icon name="Target" /> {formatDate(l.expected_on).slice(0, -5)}
                    </span>
                )}
                {!!l.quotations_count && (
                    <span className="inline-flex items-center gap-1" title={t('Quotations')}>
                        <Icon name="FileText" /> {l.quotations_count}
                    </span>
                )}
                {l.owner && (
                    <span className="ml-auto">
                        <Avatar name={l.owner.name} size={26} />
                    </span>
                )}
            </div>
        </article>
    );
}
