import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Board } from '@/components/office/board';
import { Segments, TagChip } from '@/components/office/crm';
import type { SegmentBar } from '@/components/office/crm';
import { FormDialog } from '@/components/office/form';
import { LostDialog, SalesNav, leadFields } from '@/components/office/sales';
import type { Lead, LeadChoices } from '@/components/office/sales';
import { Avatar, DataTable, PageHeader, StatTile, Status, Tabs, showErrors } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Props = LeadChoices & { leads: Lead[]; all: boolean; segments: SegmentBar };

const title = (l: Lead) => l.organization || l.name;
const tzs = (n: number) => formatMoney(n, 'TZS');

export default function Leads(props: Props) {
    const { leads, all, statuses, users, sources, segments } = props;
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
    const open = shown.filter((l) => props.open.includes(l.status));
    const done = shown.filter((l) => l.status === 'converted').length;
    const lost = shown.filter((l) => l.status === 'lost').length;
    const query = usePage().url.split('?')[1];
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
                <StatTile name={t('Nobody responsible yet')} value={open.filter((l) => !l.owner_id).length} icon="UserPlus" />
                <StatTile name={t('Became a client, of those decided')} value={done + lost ? `${Math.round((done / (done + lost)) * 100)}%` : '–'} icon="Handshake" />
                <StatTile
                    name={t('Late or without a next step')}
                    value={late + waiting}
                    icon="Warning"
                    href="/office/follow-ups"
                />
            </div>
            <Segments bar={segments} url="/office/leads" keep={{ all: all ? 1 : null }} />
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
                    <a href={`/office/leads/export${query ? `?${query}` : ''}`} className="hover:underline">CSV</a>
                </span>
            </div>
            {view === 'board' ? (
                <LeadBoard leads={shown} statuses={statuses} reasons={props.reasons} />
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
                        { label: 'Tags', cell: (l) => <span className="flex max-w-52 flex-wrap gap-1">{l.tags.map((x) => <TagChip key={x.id} tag={x} />)}</span> },
                        { label: 'Score', className: 'tabular-nums', cell: (l) => l.score || '–' },
                        { label: 'Next step', cell: (l) => <NextStep lead={l} /> },
                        { label: 'Value', className: 'text-right tabular-nums whitespace-nowrap', cell: (l) => (l.value ? tzs(l.value) : '–') },
                        { label: 'Status', cell: (l) => <Status value={l.status} /> },
                    ]}
                />
            )}
        </>
    );
}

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

/** A lead that is dropped on "converted" opens its page, where the client and the deal are filled in. */
function LeadBoard({ leads, statuses, reasons }: { leads: Lead[]; statuses: string[]; reasons: string[] }) {
    const [losing, setLosing] = useState<Lead | null>(null);
    const move = (lead: Lead, status: string, settle: () => void) => {
        if (status === 'lost') {
            setLosing(lead);

            return false;
        }

        if (status === 'converted') {
            router.visit(`/office/leads/${lead.id}?convert=1`);

            return false;
        }

        router.post(`/office/leads/${lead.id}/move`, { status }, { preserveScroll: true, preserveState: true, onError: showErrors, onFinish: settle });

        return true;
    };

    return (
        <>
            <Board
                columns={statuses.map((s) => ({ id: s, name: label(s) }))}
                items={leads}
                columnOf={(l) => l.status}
                title={title}
                fixed={(l) => l.status === 'converted'}
                card={(l) => <Card lead={l} />}
                onMove={move}
            />
            <LostDialog lead={losing && { id: losing.id, name: title(losing) }} reasons={reasons} onClose={() => setLosing(null)} />
        </>
    );
}

function Card({ lead: l }: { lead: Lead }) {
    return (
        <article className="rounded-xl border border-(--o-border) bg-white p-3.5">
            <Link href={`/office/leads/${l.id}`} draggable={false} className="font-medium break-words hover:text-(--o-primary)">
                {title(l)}
            </Link>
            <p className="text-xs break-words text-(--o-muted)">
                {[l.organization && l.name, l.service].filter(Boolean).join(' · ') || l.email}
            </p>
            {l.tags.length > 0 && <div className="mt-2 flex flex-wrap gap-1">{l.tags.map((x) => <TagChip key={x.id} tag={x} />)}</div>}
            <div className="mt-2.5 flex flex-wrap items-center gap-2.5 text-xs text-(--o-muted)">
                <span>{label(l.source)}</span>
                {!l.closed_at && (
                    <span className="inline-flex items-center gap-1">
                        <Icon name="Phone" /> <NextStep lead={l} />
                    </span>
                )}
                {l.lost_reason && <span>{label(l.lost_reason)}</span>}
                {l.score !== 0 && !l.closed_at && <span className="inline-flex items-center gap-1 tabular-nums" title={t('Score')}><Icon name="Star" /> {l.score}</span>}
                {l.value > 0 && <span className="tabular-nums">{tzs(l.value)}</span>}
                {l.owner && (
                    <span className="ml-auto">
                        <Avatar name={l.owner.name} size={26} />
                    </span>
                )}
            </div>
        </article>
    );
}
