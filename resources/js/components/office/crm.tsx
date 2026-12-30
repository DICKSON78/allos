import { Link, router, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import type { FieldDef, FormValues } from '@/components/office/form';
import { ActionButton, DataTable, Empty, Modal, Status, showErrors } from '@/components/office/ui';
import { api } from '@/lib/api';
import { currencyDecimals, formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option, Person } from '@/types/office';

/** 12,500,000 -> "TZS 12.5M", so it fits a tile. */
export const shortMoney = (n: number, currency: string) => {
    const units = n / 10 ** currencyDecimals(currency);

    return units >= 1_000_000 ? `${currency} ${(units / 1_000_000).toLocaleString('en-US', { maximumFractionDigits: 1 })}M` : `${currency} ${Math.round(units).toLocaleString('en-US')}`;
};

/** Money in more than one currency is never added up. */
export const sums = (list: { value: number; currency: string }[]) =>
    [...new Set(list.map((x) => x.currency))]
        .sort()
        .map((c): [string, number] => [c, list.filter((x) => x.currency === c).reduce((n, x) => n + x.value, 0)])
        .filter(([, n]) => n > 0)
        .map(([c, n]) => shortMoney(n, c))
        .join(' · ');

/** "120050" cents -> "1200.5", as it is typed in a form. */
export const typed = (n: number, currency: string) => (n ? String(n / 10 ** currencyDecimals(currency)) : null);

// Fields of our own

export type CustomField = { id: number; key: string; label: string; type: string; options: string[] | null; required: boolean };
export type Custom = Record<string, string | number> | null;

const inputs: Record<string, FieldDef['type']> = { long_text: 'textarea', number: 'number', date: 'date', choice: 'select', yes_no: 'checkbox' };

export const customFields = (fields: CustomField[]): FieldDef[] =>
    fields.map((f) => ({
        name: `custom_${f.key}`,
        label: f.label,
        type: inputs[f.type] ?? 'text',
        required: f.required && f.type !== 'yes_no',
        half: f.type !== 'long_text',
        ...(f.type === 'number' ? { step: 'any' } : {}),
        ...(f.type === 'long_text' ? { rows: 3 } : {}),
        ...(f.type === 'choice' ? { options: (f.options ?? []).map((o) => ({ id: o, name: o })), none: 'Not chosen' } : {}),
    }));

export const customValues = (fields: CustomField[], custom: Custom): FormValues =>
    Object.fromEntries(fields.map((f) => [`custom_${f.key}`, f.type === 'yes_no' ? !!custom?.[f.key] : (custom?.[f.key] ?? null)]));

export const customFacts = (fields: CustomField[], custom: Custom): [string, string][] =>
    fields.map((f) => {
        const v = custom?.[f.key];

        return [f.label, f.type === 'yes_no' ? t(v ? 'Yes' : 'No') : v === undefined ? '–' : f.type === 'date' ? formatDate(String(v)) : f.type === 'number' ? Number(v).toLocaleString('en-US') : String(v)];
    });

// Tags

export type Tag = { id: number; name: string; color: string };

const chips: Record<string, string> = {
    blue: 'bg-[#e6e9f8] text-[#2c3892]',
    sky: 'bg-[#dff2fc] text-[#0b5f8a]',
    green: 'bg-green-50 text-green-800',
    amber: 'bg-amber-50 text-amber-900',
    red: 'bg-red-50 text-red-800',
    gray: 'bg-slate-100 text-slate-700',
};

export const TagChip = ({ tag, onRemove }: { tag: Omit<Tag, 'id'>; onRemove?: () => void }) => (
    <span className={cn('inline-flex max-w-full items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium', chips[tag.color] ?? chips.blue)}>
        <span className="truncate">{tag.name}</span>
        {onRemove && (
            <button type="button" onClick={onRemove} aria-label={t('Remove the tag :name', { name: tag.name })} className="opacity-60 hover:opacity-100">
                <Icon name="X" size={12} />
            </button>
        )}
    </span>
);

/** The tags of a record. Typing a new one makes it. */
export function Tags({ on, id, tags }: { on: 'lead' | 'client' | 'deal'; id: number; tags: Tag[] }) {
    const [adding, setAdding] = useState(false);
    const [name, setName] = useState('');
    const url = `/office/crm/tags/${on}/${id}`;
    const add = (e: FormEvent) => {
        e.preventDefault();

        if (name.trim()) {
            router.post(url, { name: name.trim() }, { preserveScroll: true, onError: showErrors, onSuccess: () => setName('') });
        }
    };

    return (
        <div className="mb-5 flex flex-wrap items-center gap-2" aria-label={t('Tags')}>
            {tags.map((x) => (
                <TagChip key={x.id} tag={x} onRemove={() => router.post(`${url}/${x.id}`, { _method: 'delete' }, { preserveScroll: true, onError: showErrors })} />
            ))}
            {adding ? (
                <form onSubmit={add} className="inline-flex items-center gap-1.5">
                    <input
                        autoFocus
                        className="form-input h-8! w-36 py-0! text-xs"
                        maxLength={60}
                        placeholder={t('Name of the tag')}
                        aria-label={t('Name of the tag')}
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        onKeyDown={(e) => e.key === 'Escape' && setAdding(false)}
                    />
                    <button type="submit" className="btn-primary btn-xs">{t('Add')}</button>
                    <button type="button" className="btn-outline btn-xs" aria-label={t('Close')} onClick={() => setAdding(false)}><Icon name="X" size={12} /></button>
                </form>
            ) : (
                <button type="button" className="inline-flex items-center gap-1 rounded-full border border-dashed border-(--o-input-border) px-2.5 py-0.5 text-xs text-(--o-muted) hover:border-(--o-primary) hover:text-(--o-primary-dark)" onClick={() => setAdding(true)}>
                    <Icon name="Plus" size={12} /> {t('Tag')}
                </button>
            )}
        </div>
    );
}

// Segments

type Rule = { field: string; op: string; value: string | number | null };
type Field = { key: string; label: string; type: string; ops: string[]; options?: Option[] };
export type SegmentBar = { on: string; fields: Field[]; saved: { id: number; name: string; rules: Rule[]; match: string; user_id: number | null }[]; rules: Rule[]; match: string; segment: number | null };

const words: Record<string, string> = {
    contains: 'contains', contains_not: 'does not contain', is: 'is', is_not: 'is not', empty: 'is empty', filled: 'is filled in', more: 'more than', less: 'less than',
    older_than: 'more days ago than', within: 'in the last days', next: 'in the next days', before: 'before', after: 'after', yes: 'yes', no: 'no',
};
const alone = ['empty', 'filled', 'yes', 'no'];
const days = ['older_than', 'within', 'next'];

/** Chooses a saved segment, or asks a new question about the list below. */
export function Segments({ bar, url, keep = {} }: { bar: SegmentBar; url: string; keep?: Record<string, string | number | null | undefined> }) {
    const { can, user } = usePage().props.auth;
    const [open, setOpen] = useState(false);
    const go = (query: Record<string, string | number | null | undefined>) =>
        router.get(url, Object.fromEntries(Object.entries({ ...keep, ...query }).filter(([, v]) => v !== null && v !== undefined && v !== '')) as Record<string, string>, { preserveState: true, preserveScroll: true });
    const current = bar.saved.find((s) => s.id === bar.segment);
    const mine = current && (current.user_id ? current.user_id === user.id : can.includes('crm.admin'));
    const say = (r: Rule) => {
        const f = bar.fields.find((x) => x.key === r.field);
        const value = f?.options?.find((o) => String(o.id) === String(r.value))?.name ?? r.value;

        return f ? [t(f.label), t(words[r.op]), value].filter((x) => x !== null).join(' ') : t('A field that is gone');
    };

    return (
        <div className="mb-4 flex flex-wrap items-center gap-2">
            {bar.saved.length > 0 && (
                <select className="form-select w-auto!" aria-label={t('Segment')} value={bar.segment ?? ''} onChange={(e) => go({ segment: e.target.value })}>
                    <option value="">{t('No segment')}</option>
                    {bar.saved.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
            )}
            <button type="button" className="btn-outline" onClick={() => setOpen(true)}>
                <Icon name="SlidersHorizontal" size={16} /> {bar.rules.length ? t('Change the conditions') : t('Conditions')}
            </button>
            {bar.rules.map((r, i) => (
                <span key={i} className="inline-flex items-center gap-1.5 text-xs">
                    {i > 0 && <span className="text-(--o-muted)">{t(bar.match === 'any' ? 'or' : 'and')}</span>}
                    <span className="rounded-full bg-(--o-tint) px-3 py-1 font-medium text-(--o-primary-dark)">{say(r)}</span>
                </span>
            ))}
            {bar.rules.length > 0 && (
                <button type="button" className="text-xs font-medium text-(--o-primary-dark) hover:underline" onClick={() => go({})}>{t('Clear')}</button>
            )}
            {mine && <ActionButton href={`/office/crm/segments/${current.id}`} method="delete" icon="Trash" title={t('Remove this segment')} confirm={t('Remove the segment :name? The records stay.', { name: current.name })} />}
            <Modal wide open={open} onClose={() => setOpen(false)} title={t('Conditions')} subtitle={t('The list shows what fits today, also when it is opened later.')}>
                <RuleForm bar={bar} current={mine ? current : undefined} share={can.includes('crm.admin')} onShow={(rules, match) => { setOpen(false); go({ rules: rules.length ? JSON.stringify(rules) : '', match: match === 'any' ? match : '' }); }} onSaved={() => setOpen(false)} />
            </Modal>
        </div>
    );
}

function RuleForm({ bar, current, share, onShow, onSaved }: { bar: SegmentBar; current?: SegmentBar['saved'][number]; share: boolean; onShow: (rules: Rule[], match: string) => void; onSaved: () => void }) {
    const fresh = (field = bar.fields[0]): Rule => ({ field: field.key, op: field.ops[0], value: field.options?.[0]?.id ?? '' });
    const [rules, setRules] = useState<Rule[]>(bar.rules.length ? bar.rules : [fresh()]);
    const [match, setMatch] = useState(bar.match);
    const [name, setName] = useState(current?.name ?? '');
    const [shared, setShared] = useState(current ? current.user_id === null : false);
    const [error, setError] = useState('');
    const id = useId();
    const change = (i: number, part: Partial<Rule>) => setRules(rules.map((r, n) => (n === i ? { ...r, ...part } : r)));
    const save = (over: boolean) =>
        router[over ? 'put' : 'post'](over ? `/office/crm/segments/${current!.id}` : '/office/crm/segments', { on: bar.on, name, match, shared, rules }, { onError: (e) => setError(Object.values(e)[0]), onSuccess: onSaved });

    return (
        <form onSubmit={(e) => { e.preventDefault(); onShow(rules, match); }}>
            <div className="space-y-3">
                {rules.map((r, i) => {
                    const f = bar.fields.find((x) => x.key === r.field) ?? bar.fields[0];

                    return (
                        <div key={i} className="flex flex-wrap items-center gap-2">
                            <select className="form-select min-w-40 flex-1" aria-label={t('Field')} value={f.key} onChange={(e) => change(i, fresh(bar.fields.find((x) => x.key === e.target.value)))}>
                                {bar.fields.map((x) => <option key={x.key} value={x.key}>{t(x.label)}</option>)}
                            </select>
                            <select className="form-select min-w-36 flex-1" aria-label={t('Question')} value={r.op} onChange={(e) => change(i, { op: e.target.value, value: f.options ? r.value : '' })}>
                                {f.ops.map((o) => <option key={o} value={o}>{t(words[o])}</option>)}
                            </select>
                            {alone.includes(r.op) ? <span className="hidden min-w-36 flex-1 sm:block" /> : f.options ? (
                                <select className="form-select min-w-36 flex-1" aria-label={t('Answer')} value={r.value ?? ''} onChange={(e) => change(i, { value: e.target.value })}>
                                    {f.options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                                </select>
                            ) : (
                                <input
                                    className="form-input min-w-36 flex-1"
                                    aria-label={t('Answer')}
                                    required
                                    type={days.includes(r.op) || f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'}
                                    step={days.includes(r.op) ? 1 : 'any'}
                                    min={days.includes(r.op) ? 0 : undefined}
                                    placeholder={days.includes(r.op) ? t('Days') : undefined}
                                    value={r.value ?? ''}
                                    onChange={(e) => change(i, { value: e.target.value })}
                                />
                            )}
                            <button type="button" className="btn-outline btn-xs" aria-label={t('Remove this condition')} onClick={() => setRules(rules.filter((_, n) => n !== i))}><Icon name="X" size={14} /></button>
                        </div>
                    );
                })}
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-4">
                <button type="button" className="btn-outline btn-xs" disabled={rules.length >= 20} onClick={() => setRules([...rules, fresh()])}><Icon name="Plus" size={14} /> {t('Another condition')}</button>
                {rules.length > 1 && ['all', 'any'].map((m) => (
                    <label key={m} className="inline-flex items-center gap-2 text-sm">
                        <input type="radio" name={`${id}m`} className="accent-(--o-primary)" checked={match === m} onChange={() => setMatch(m)} /> {t(m === 'all' ? 'All have to fit' : 'One is enough')}
                    </label>
                ))}
            </div>
            <div className="mt-6 flex flex-wrap items-center gap-3 border-t border-(--o-border) pt-4">
                <input className="form-input max-w-60" placeholder={t('Name, to keep it as a segment')} aria-label={t('Name of the segment')} maxLength={100} value={name} onChange={(e) => setName(e.target.value)} />
                {share && <label className="inline-flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={shared} onChange={(e) => setShared(e.target.checked)} /> {t('For everybody')}</label>}
                {current && <button type="button" className="btn-outline" disabled={!name.trim() || !rules.length} onClick={() => save(true)}>{t('Save')}</button>}
                <button type="button" className="btn-outline" disabled={!name.trim() || !rules.length} onClick={() => save(false)}>{t(current ? 'Save as a new one' : 'Save as a segment')}</button>
                <button type="submit" className="btn-primary ml-auto">{t('Show')}</button>
            </div>
            {error && <p role="alert" className="mt-3 text-xs text-(--o-danger)">{error}</p>}
        </form>
    );
}

// Deals

export type DealRow = { id: number; title: string; status: string; currency: string; value: number; expected_on: string | null; closed_at?: string | null; stage: { id: number; name: string; chance?: number }; client?: Person; owner?: Person | null };

export function DealTable({ deals, empty, client }: { deals: DealRow[]; empty: string; client?: boolean }) {
    return (
        <DataTable
            rows={deals}
            empty={empty}
            icon="Target"
            columns={[
                {
                    label: 'Deal',
                    cell: (d) => (
                        <Link href={`/office/deals/${d.id}`} className="font-medium text-(--o-primary-dark) hover:underline">
                            {d.title}
                            {client && <span className="block text-xs font-normal text-(--o-muted)">{d.client?.name}</span>}
                        </Link>
                    ),
                },
                { label: 'Stage', cell: (d) => (d.status === 'open' ? d.stage.name : <Status value={d.status} />) },
                { label: 'Value', className: 'text-right tabular-nums whitespace-nowrap', cell: (d) => (d.value ? formatMoney(d.value, d.currency) : '–') },
                { label: 'Expected', cell: (d) => formatDate(d.status === 'open' ? d.expected_on : d.closed_at) },
            ]}
        />
    );
}

// History

type Item = { kind: string; at: string; title: string; text: string | null; url: string | null; by: string | null; type: string | null };
export type HistoryPage = { items: Item[]; next: string | null };

const signs: Record<string, IconName> = {
    call: 'Phone', whatsapp: 'ChatCircleText', email: 'EnvelopeSimple', meeting: 'UsersThree', visit: 'MapPin', demo: 'Laptop', task: 'ListChecks', note: 'PencilSimple',
    contact: 'Phone', deal: 'Target', quotation: 'FileText', contract: 'Signature', invoice: 'Invoice', project: 'Kanban', ticket: 'Lifebuoy', won: 'CheckCircle', lost: 'XCircle',
};
const kindNames: Record<string, string> = { contact: 'Contacts', deal: 'Deals', quotation: 'Quotations', contract: 'Contracts', invoice: 'Money', project: 'Projects', ticket: 'Support', email: 'Emails' };

/** Everything that happened with a client, newest first. */
export function History({ first, kinds, url }: { first: HistoryPage; kinds: string[]; url: string }) {
    const [kind, setKind] = useState('');
    // The first page comes with the page itself, so it is new again after every action.
    const [more, setMore] = useState<{ of: HistoryPage; kind: string; page: HistoryPage } | null>(null);
    const [busy, setBusy] = useState(false);
    const shown = more && more.kind === kind && (kind || more.of === first) ? more.page : kind ? null : first;
    const load = async (which: string, before: string | null, have: Item[]) => {
        setBusy(true);

        try {
            const page = await api<HistoryPage>(`${url}?${new URLSearchParams({ ...(which ? { kind: which } : {}), ...(before ? { before } : {}) })}`);
            setMore({ of: first, kind: which, page: { items: [...have, ...page.items], next: page.next } });
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <div className="tabs mb-4 flex-wrap" role="group" aria-label={t('Kind')}>
                {['', ...kinds].map((k) => (
                    <button key={k || 'all'} type="button" className="tab" aria-pressed={k === kind} onClick={() => { setKind(k); void (k && load(k, null, [])); }}>
                        {t(k ? (kindNames[k] ?? k) : 'All')}
                    </button>
                ))}
            </div>
            {shown?.items.length === 0 && <Empty icon="Clock" message={t('Nothing has happened yet.')} />}
            <ol className={cn('relative space-y-5 before:absolute before:top-2 before:bottom-2 before:left-[17px] before:w-px before:bg-(--o-border)', (busy || !shown) && 'opacity-60')}>
                {(shown?.items ?? []).map((i, n) => (
                    <li key={`${i.at}${n}`} className="relative flex gap-3">
                        <span className={cn('z-1 grid size-9 shrink-0 place-items-center rounded-full', i.type === 'won' ? 'bg-green-50 text-green-700' : i.type === 'lost' ? 'bg-red-50 text-red-700' : 'bg-(--o-primary-light) text-(--o-primary-dark)')}>
                            <Icon name={signs[i.type ?? ''] ?? signs[i.kind] ?? 'Clock'} size={16} label={label(i.type ?? i.kind)} />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="font-medium break-words">{i.url ? <Link href={i.url} className="hover:text-(--o-primary-dark) hover:underline">{i.title}</Link> : i.title}</p>
                            {i.text && <p className="mt-0.5 line-clamp-6 text-sm break-words whitespace-pre-line">{i.text}</p>}
                            <p className="mt-0.5 text-xs text-(--o-muted)">{[formatDateTime(i.at), i.by].filter(Boolean).join(' · ')}</p>
                        </div>
                    </li>
                ))}
            </ol>
            {shown?.next && <button type="button" className="btn-outline btn-xs mt-5" disabled={busy} onClick={() => void load(kind, shown.next, shown.items)}>{t('Show earlier')}</button>}
        </>
    );
}

// Money for each month

export type Column = { key: string; name: string; short: string; won: number; likely: number; target: number };

/** What was won, what is likely on top of it, and a line at the height of the target. */
export function MoneyBars({ columns, currency }: { columns: Column[]; currency: string }) {
    const top = Math.max(...columns.flatMap((c) => [c.won + c.likely, c.target]), 1);
    const at = (n: number) => `${(n / top) * 84}%`;
    const guess = columns.some((c) => c.likely > 0);

    return (
        <>
            <div className="flex h-56 gap-1 sm:gap-2">
                {columns.map((c) => {
                    const facts: [string, string, number][] = [['Won', '#2c3892', c.won], ...(guess ? ([['Likely', '#109fe3', c.likely]] as [string, string, number][]) : []), ...(c.target ? ([['Target', '#64748b', c.target]] as [string, string, number][]) : [])];

                    return (
                        <div key={c.key} className="group relative flex min-w-0 flex-1 flex-col text-center" tabIndex={0} aria-label={`${c.name}: ${facts.map(([n, , v]) => `${t(n)} ${formatMoney(v, currency)}`).join(', ')}`}>
                            <div className="relative flex-1">
                                <div className="absolute inset-x-0 bottom-0 mx-auto flex max-w-9 flex-col justify-end gap-0.5" style={{ height: c.won + c.likely ? at(c.won + c.likely) : '2px' }}>
                                    {c.likely > 0 && <div className="rounded-t-[4px] bg-(--o-primary)" style={{ flexGrow: c.likely }} />}
                                    {c.won > 0 && <div className={cn('bg-[#2c3892]', !c.likely && 'rounded-t-[4px]')} style={{ flexGrow: c.won }} />}
                                    {!c.won && !c.likely && <div className="h-0.5 bg-(--o-border)" />}
                                </div>
                                {c.target > 0 && <div className="absolute inset-x-0 mx-auto max-w-11 border-t-2 border-slate-500" style={{ bottom: at(c.target) }} />}
                            </div>
                            <span className="mt-2 truncate text-xs text-(--o-muted)">{c.short}</span>
                            <div role="tooltip" className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-xl border border-(--o-border) bg-white px-3 py-2 text-left text-xs whitespace-nowrap shadow-md group-hover:block group-focus:block">
                                <strong className="block">{c.name}</strong>
                                {facts.map(([n, color, v]) => (
                                    <span key={n} className="mt-1 flex items-center gap-1.5 tabular-nums"><span className="size-2.5 rounded-[3px]" style={{ background: color }} /> {t(n)}: {formatMoney(v, currency)}</span>
                                ))}
                            </div>
                        </div>
                    );
                })}
            </div>
            <p className="mt-3 flex flex-wrap gap-4 text-xs text-(--o-muted)">
                <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded-[4px] bg-[#2c3892]" /> {t('Won')}</span>
                {guess && <span className="inline-flex items-center gap-1.5"><span className="size-3 rounded-[4px] bg-(--o-primary)" /> {t('Likely')}</span>}
                {columns.some((c) => c.target > 0) && <span className="inline-flex items-center gap-1.5"><span className="w-4 border-t-2 border-slate-500" /> {t('Target')}</span>}
            </p>
        </>
    );
}
