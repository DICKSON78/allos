import { Link, useForm } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { NoMail, TextEditor } from '@/components/office/mail';
import { RuleRows } from '@/components/office/rules';
import type { Field, Rule } from '@/components/office/rules';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, Empty, PageHeader, Pagination, Panel, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Step = { kind: string; wait_days: number; subject: string; body: string | null };
type Run = { id: number; name: string; email: string; status: string; reason: string | null; step: number; next_at: string | null; created_at: string; lead: { id: number } | null; deal: { id: number; title: string } | null; user: Person | null };
type Props = {
    sequence: { id: number; name: string; active: boolean; auto: boolean; rules: Rule[]; match: string; steps: (Step & { id: number })[] };
    kinds: string[];
    fields: Field[];
    canMail: boolean;
    runs: Paginated<Run>;
    reasons: Record<string, number>;
};

const kindNames: Record<string, string> = { email: 'Send an email', call: 'Plan a call', whatsapp: 'Plan a WhatsApp message', task: 'Plan a task' };

export default function SequencePage({ sequence: s, kinds, fields, canMail, runs, reasons }: Props) {
    const form = useForm({ name: s.name, active: s.active, auto: s.auto, match: s.match, rules: s.rules, steps: s.steps.map(({ kind, wait_days, subject, body }): Step => ({ kind, wait_days, subject, body: body ?? '' })) });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const url = `/office/crm/automation/sequences/${s.id}`;
    const change = (i: number, part: Partial<Step>) => setData('steps', data.steps.map((x, n) => (n === i ? { ...x, ...part } : x)));
    const up = (i: number) => setData('steps', data.steps.map((x, n) => (n === i - 1 ? data.steps[i] : n === i ? data.steps[i - 1] : x)));
    const add = (kind: string) => setData('steps', [...data.steps, { kind, wait_days: data.steps.length ? 2 : 0, subject: '', body: '' }]);
    // The day on which a step comes when nobody answers.
    const day = (i: number) => data.steps.slice(0, i + 1).reduce((n, x) => n + Number(x.wait_days || 0), 0);

    return (
        <>
            <PageHeader title={s.name} subtitle={t('Stops by itself when the person answers, says no, or the matter is decided')} icon="Robot" back="/office/crm/automation?tab=sequences" badge={<Status value={s.active ? 'active' : 'inactive'} />}>
                <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this sequence?')} />
            </PageHeader>
            <SalesNav />
            {!canMail && <NoMail />}
            <form className="grid items-start gap-5 *:min-w-0 xl:grid-cols-[1fr_400px]" onSubmit={(e) => { e.preventDefault(); form.put(url, { preserveScroll: true }); }}>
                <Panel title={t('Steps')} icon="ListChecks">
                    {data.steps.length === 0 && <Empty icon="ListChecks" message={t('Add the first step.')} />}
                    <ol className="space-y-4">
                        {data.steps.map((x, i) => (
                            <li key={i} className="rounded-2xl border border-(--o-border) p-4">
                                <div className="mb-3 flex flex-wrap items-center gap-2">
                                    <span className="grid size-7 place-items-center rounded-full bg-(--o-tint) text-xs font-semibold">{i + 1}</span>
                                    <select className="form-select w-auto!" aria-label={t('What')} value={x.kind} onChange={(e) => change(i, { kind: e.target.value })}>{kinds.map((k) => <option key={k} value={k}>{t(kindNames[k] ?? k)}</option>)}</select>
                                    <label className="inline-flex items-center gap-2 text-sm"><input type="number" min={0} max={365} required className="form-input w-20!" value={x.wait_days} onChange={(e) => change(i, { wait_days: Number(e.target.value) })} /> {t(i ? 'days after the step before' : 'days after the start')}</label>
                                    <span className="ml-auto inline-flex items-center gap-1.5">
                                        <span className="mr-1 text-xs text-(--o-muted)">{t('Day :n', { n: day(i) })}</span>
                                        {i > 0 && <button type="button" className="btn-outline btn-xs" aria-label={t('Move up')} title={t('Move up')} onClick={() => up(i)}><Icon name="CaretUp" size={14} /></button>}
                                        <button type="button" className="btn-outline btn-xs" aria-label={t('Remove this step')} title={t('Remove this step')} onClick={() => setData('steps', data.steps.filter((_, n) => n !== i))}><Icon name="Trash" size={14} /></button>
                                    </span>
                                </div>
                                <input className="form-input mb-3" required maxLength={200} placeholder={t(x.kind === 'email' ? 'Subject' : 'What has to be done')} aria-label={t(x.kind === 'email' ? 'Subject' : 'What has to be done')} value={x.subject} onChange={(e) => change(i, { subject: e.target.value })} />
                                {errors[`steps.${i}.subject`] && <p role="alert" className="-mt-2 mb-2 text-xs text-(--o-danger)">{errors[`steps.${i}.subject`]}</p>}
                                {x.kind === 'email' && <TextEditor name="Text" rows={7} value={x.body ?? ''} onChange={(body) => change(i, { body })} error={errors[`steps.${i}.body`]} />}
                            </li>
                        ))}
                    </ol>
                    <div className="mt-4 flex flex-wrap gap-2">{kinds.map((k) => <button key={k} type="button" className="btn-outline btn-xs" disabled={data.steps.length >= 20} onClick={() => add(k)}><Icon name="Plus" size={14} /> {t(kindNames[k] ?? k)}</button>)}</div>
                </Panel>
                <Panel title={t('Start')} icon="Play">
                    <div className="grid gap-4">
                        <label><span className="form-label block">{t('Name')} <span className="text-(--o-danger)">*</span></span><input className="form-input" required maxLength={100} value={data.name} onChange={(e) => setData('name', e.target.value)} />{errors.name && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{errors.name}</span>}</label>
                        <label className="flex items-start gap-2.5"><input type="checkbox" className="mt-0.5 size-4 accent-(--o-primary)" checked={data.active} onChange={(e) => setData('active', e.target.checked)} /><span>{t('In use')}<span className="block text-xs text-(--o-muted)">{t('While it is off, everybody in it waits.')}</span></span></label>
                        {errors.active && <p role="alert" className="text-xs text-(--o-danger)">{errors.active}</p>}
                        <label className="flex items-start gap-2.5"><input type="checkbox" className="mt-0.5 size-4 accent-(--o-primary)" checked={data.auto} onChange={(e) => setData('auto', e.target.checked)} /><span>{t('Start by itself for new leads')}<span className="block text-xs text-(--o-muted)">{t('Not for imported lists. Otherwise somebody starts it on the page of a lead or deal.')}</span></span></label>
                        {data.auto && (
                            <div>
                                <p className="form-label">{t('For leads where')}</p>
                                {data.rules.length === 0 && <p className="mb-2 text-(--o-muted)">{t('Every new lead.')}</p>}
                                <RuleRows fields={fields} rules={data.rules} match={data.match} onChange={(rules, match) => setData({ ...data, rules, match })} />
                                {errors.rules && <p role="alert" className="mt-1 text-xs text-(--o-danger)">{errors.rules}</p>}
                            </div>
                        )}
                        <button type="submit" className="btn-primary justify-self-end" disabled={form.processing}>{t('Save')}</button>
                    </div>
                </Panel>
            </form>
            <h2 className="mt-8 mb-3 flex flex-wrap items-baseline gap-x-4 gap-y-1 text-base font-semibold">{t('People')} <span className="text-sm font-normal text-(--o-muted)">{Object.entries(reasons).map(([k, n]) => `${label(k)}: ${n}`).join(', ')}</span></h2>
            <DataTable
                rows={runs.data}
                empty={t('Nobody is in it yet.')}
                icon="Users"
                columns={[
                    { label: 'Person', cell: (r) => <Link href={r.deal ? `/office/deals/${r.deal.id}` : `/office/leads/${r.lead?.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{r.name}<span className="block text-xs font-normal break-all text-(--o-muted)">{r.deal?.title ?? r.email}</span></Link> },
                    { label: 'Started', cell: (r) => <>{formatDateTime(r.created_at)}<span className="block text-xs text-(--o-muted)">{r.user?.name}</span></> },
                    { label: 'Steps done', className: 'tabular-nums', cell: (r) => `${r.step} / ${s.steps.length}` },
                    { label: 'Next', cell: (r) => formatDateTime(r.next_at) },
                    { label: 'Status', cell: (r) => <Status value={r.status === 'stopped' ? (r.reason ?? 'stopped') : r.status} /> },
                    { label: '', className: 'text-right', cell: (r) => r.status === 'active' && <ActionButton href={`/office/crm/runs/${r.id}/stop`} icon="Stop">{t('Stop')}</ActionButton> },
                ]}
            />
            <Pagination page={runs} />
        </>
    );
}
