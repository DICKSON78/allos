import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { NoMail } from '@/components/office/mail';
import { RuleRows, sayRules } from '@/components/office/rules';
import type { Field, Rule } from '@/components/office/rules';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, Empty, Modal, PageHeader, Panel, Status, Tabs } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Common = { id: number; name: string; rules: Rule[]; match: string; active: boolean };
type Assign = Common & { user_ids: number[] };
type Score = Common & { points: number };
type Sequence = Common & { auto: boolean; steps_count: number; runs_count: number; active_count: number; answered_count: number };
type Props = { fields: Field[]; assign: Assign[]; scores: Score[]; users: Option[]; sequences: Sequence[]; canMail: boolean };

const url = '/office/crm/automation';

export default function Automation({ fields, assign, scores, users, sequences, canMail }: Props) {
    const [tab, setTab] = useState<'assign' | 'score' | 'sequences'>(() => (new URLSearchParams(window.location.search).get('tab') as 'score') || 'assign');
    const [edit, setEdit] = useState<{ kind: 'assign' | 'score'; rule: Assign | Score | null } | null>(null);
    const add = (kind: 'assign' | 'score') => <button type="button" className="btn-primary btn-xs" onClick={() => setEdit({ kind, rule: null })}><Icon name="Plus" size={14} /> {t('Add rule')}</button>;
    const change = (kind: 'assign' | 'score', rule: Assign | Score) => (
        <>
            <button type="button" className="btn-outline btn-xs" title={t('Edit')} aria-label={t('Edit')} onClick={() => setEdit({ kind, rule })}><Icon name="PencilSimple" size={14} /></button>
            <ActionButton href={`${url}/${kind}/${rule.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the rule :name?', { name: rule.name })} />
        </>
    );
    const when = (r: Common) => (r.rules.length ? sayRules(r.rules, r.match, fields) : t('Every new lead'));

    return (
        <>
            <PageHeader title={t('Automation')} subtitle={t('What happens with leads by itself')} icon="Robot" back="/office/crm/setup" />
            <SalesNav />
            <Tabs className="mb-5" name={t('Part')} active={tab} onChange={setTab} items={[{ key: 'assign', label: 'Who gets a lead', icon: 'UserSwitch' }, { key: 'score', label: 'Score', icon: 'Star' }, { key: 'sequences', label: 'Sequences', icon: 'EnvelopeSimple' }]} />
            {tab === 'assign' && (
                <Panel title={t('Who gets a new lead')} icon="UserSwitch" actions={add('assign')}>
                    <p className="mb-4 text-(--o-muted)">{t('The first rule that fits decides. With more than one person they take turns, and somebody on leave is passed over.')}</p>
                    {assign.length === 0 && <Empty icon="UserSwitch" message={t('No rules yet. New leads wait until somebody takes them.')} />}
                    <ol className="divide-y divide-(--o-border)">
                        {assign.map((r, i) => (
                            <li key={r.id} className="flex flex-wrap items-start justify-between gap-3 py-4">
                                <span className="flex min-w-0 gap-3">
                                    <span className="grid size-7 shrink-0 place-items-center rounded-full bg-(--o-tint) text-xs font-semibold tabular-nums">{i + 1}</span>
                                    <span className="min-w-0">
                                        <span className="font-medium break-words">{r.name} {!r.active && <Status value="inactive" />}</span>
                                        <span className="block text-sm break-words text-(--o-muted)">{when(r)}</span>
                                        <span className="mt-1 block text-sm break-words">{r.user_ids.map((id) => users.find((u) => u.id === id)?.name ?? t('Somebody who left')).join(' → ')}</span>
                                    </span>
                                </span>
                                <span className="inline-flex gap-1.5">
                                    {i > 0 && <ActionButton href={`${url}/assign/${r.id}/up`} icon="CaretUp" title={t('Move :name up', { name: r.name })} />}
                                    {change('assign', r)}
                                </span>
                            </li>
                        ))}
                    </ol>
                </Panel>
            )}
            {tab === 'score' && (
                <Panel title={t('Points')} icon="Star" actions={add('score')}>
                    <p className="mb-4 text-(--o-muted)">{t('The points of every rule that fits are added up. The leads with the most are worth the first call.')}</p>
                    {scores.length === 0 && <Empty icon="Star" message={t('No rules yet.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {scores.map((r) => (
                            <li key={r.id} className="flex items-start justify-between gap-3 py-4">
                                <span className="flex min-w-0 gap-3">
                                    <span className={`grid h-7 min-w-12 shrink-0 place-items-center rounded-full px-2 text-xs font-semibold tabular-nums ${r.points > 0 ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800'}`}>{r.points > 0 ? `+${r.points}` : r.points}</span>
                                    <span className="min-w-0"><span className="font-medium break-words">{r.name} {!r.active && <Status value="inactive" />}</span><span className="block text-sm break-words text-(--o-muted)">{when(r)}</span></span>
                                </span>
                                <span className="inline-flex shrink-0 gap-1.5">{change('score', r)}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            {tab === 'sequences' && (
                <>
                    {!canMail && <NoMail />}
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <p className="max-w-2xl text-(--o-muted)">{t('Emails and reminders that follow each other in working hours. They stop when the person answers, says no, or the matter is decided.')}</p>
                        <FormDialog trigger={t('Add sequence')} icon="Plus" title={t('Add sequence')} fields={[{ name: 'name', label: 'Name', required: true, placeholder: 'After a trade fair' }]} action={`${url}/sequences`} />
                    </div>
                    <DataTable
                        rows={sequences}
                        empty={t('No sequences yet.')}
                        icon="EnvelopeSimple"
                        columns={[
                            { label: 'Sequence', cell: (s) => <Link href={`${url}/sequences/${s.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{s.name}</Link> },
                            { label: 'Starts', cell: (s) => (s.auto ? when(s) : t('By hand')) },
                            { label: 'Steps', cell: (s) => s.steps_count },
                            { label: 'On the way', cell: (s) => s.active_count },
                            { label: 'Answered', cell: (s) => (s.runs_count ? `${s.answered_count} / ${s.runs_count}` : '–') },
                            { label: 'Status', cell: (s) => <Status value={s.active ? 'active' : 'inactive'} /> },
                        ]}
                    />
                </>
            )}
            <Modal wide open={edit !== null} onClose={() => setEdit(null)} title={t(edit?.rule ? 'Edit rule' : 'Add rule')}>
                {edit && <RuleDialog key={`${edit.kind}${edit.rule?.id ?? 0}`} {...edit} fields={fields} users={users} onDone={() => setEdit(null)} />}
            </Modal>
        </>
    );
}

function RuleDialog({ kind, rule, fields, users, onDone }: { kind: 'assign' | 'score'; rule: Assign | Score | null; fields: Field[]; users: Option[]; onDone: () => void }) {
    const form = useForm({ name: rule?.name ?? '', active: rule?.active ?? true, match: rule?.match ?? 'all', rules: rule?.rules ?? [], user_ids: rule && 'user_ids' in rule ? rule.user_ids : [], points: rule && 'points' in rule ? String(rule.points) : '10' });
    const { data, setData } = form;
    const errors = Object.entries(form.errors as Record<string, string>);
    const usable = kind === 'score' ? fields.filter((f) => f.key !== 'score') : fields;
    // In the order in which they take turns.
    const toggle = (id: number) => setData('user_ids', data.user_ids.includes(id) ? data.user_ids.filter((x) => x !== id) : [...data.user_ids, id]);

    return (
        <form
            className="grid gap-5"
            onSubmit={(e) => {
                e.preventDefault();
                form[rule ? 'put' : 'post'](`${url}/${kind}${rule ? `/${rule.id}` : ''}`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            <div className="grid gap-4 sm:grid-cols-[1fr_auto]">
                <label><span className="form-label block">{t('Name')} <span className="text-(--o-danger)">*</span></span><input className="form-input" required maxLength={100} value={data.name} onChange={(e) => setData('name', e.target.value)} /></label>
                {kind === 'score' && <label><span className="form-label block">{t('Points')} <span className="text-(--o-danger)">*</span></span><input type="number" min={-100} max={100} required className="form-input w-32" value={data.points} onChange={(e) => setData('points', e.target.value)} /></label>}
            </div>
            <fieldset>
                <legend className="form-label">{t('For leads where')}</legend>
                {data.rules.length === 0 && <p className="mb-2 text-(--o-muted)">{t(kind === 'score' ? 'Add at least one condition.' : 'Every new lead.')}</p>}
                <RuleRows fields={usable} rules={data.rules} match={data.match} onChange={(rules, match) => setData({ ...data, rules, match })} />
            </fieldset>
            {kind === 'assign' && (
                <fieldset>
                    <legend className="form-label">{t('Goes to')}</legend>
                    <div className="flex flex-wrap gap-2">
                        {users.map((u) => {
                            const at = data.user_ids.indexOf(u.id as number);

                            return <button key={u.id} type="button" className="tab" aria-pressed={at >= 0} onClick={() => toggle(u.id as number)}>{at >= 0 && <span className="tabular-nums">{at + 1}.</span>} {u.name}</button>;
                        })}
                    </div>
                    <p className="form-hint">{t('With more than one, they take turns in this order.')}</p>
                </fieldset>
            )}
            <label className="flex items-center gap-2.5"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={data.active} onChange={(e) => setData('active', e.target.checked)} /> {t('In use')}</label>
            {errors.map(([k, v]) => <p key={k} role="alert" className="text-xs text-(--o-danger)">{v}</p>)}
            <div className="modal-footer mt-0!"><button type="submit" className="btn-primary" disabled={form.processing}>{t('Save')}</button></div>
        </form>
    );
}
