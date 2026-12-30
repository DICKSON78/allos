import { useId } from 'react';
import { Icon } from '@/components/icon';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

export type Rule = { field: string; op: string; value: string | number | null };
export type Field = { key: string; label: string; type: string; ops: string[]; options?: Option[] };

const words: Record<string, string> = {
    contains: 'contains', contains_not: 'does not contain', is: 'is', is_not: 'is not', empty: 'is empty', filled: 'is filled in', more: 'more than', less: 'less than',
    older_than: 'more days ago than', within: 'in the last days', next: 'in the next days', before: 'before', after: 'after', yes: 'yes', no: 'no',
};
const alone = ['empty', 'filled', 'yes', 'no'];
const days = ['older_than', 'within', 'next'];

export const freshRule = (field: Field): Rule => ({ field: field.key, op: field.ops[0], value: field.options?.[0]?.id ?? '' });

/** "Last contact more days ago than 60". */
export const sayRule = (r: Rule, fields: Field[]) => {
    const f = fields.find((x) => x.key === r.field);
    const value = f?.options?.find((o) => String(o.id) === String(r.value))?.name ?? r.value;

    return f ? [t(f.label), t(words[r.op]), value].filter((x) => x !== null).join(' ') : t('A field that is gone');
};

export const sayRules = (rules: Rule[], match: string, fields: Field[]) => rules.map((r) => sayRule(r, fields)).join(` ${t(match === 'any' ? 'or' : 'and')} `);

/** The conditions themselves, one line each. */
export function RuleRows({ fields, rules, match, onChange }: { fields: Field[]; rules: Rule[]; match: string; onChange: (rules: Rule[], match: string) => void }) {
    const id = useId();
    const change = (i: number, part: Partial<Rule>) => onChange(rules.map((r, n) => (n === i ? { ...r, ...part } : r)), match);

    return (
        <>
                <div className="space-y-3">
                    {rules.map((r, i) => {
                        const f = fields.find((x) => x.key === r.field) ?? fields[0];

                        return (
                            <div key={i} className="flex flex-wrap items-center gap-2">
                                <select className="form-select min-w-40 flex-1" aria-label={t('Field')} value={f.key} onChange={(e) => change(i, freshRule(fields.find((x) => x.key === e.target.value)!))}>
                                    {fields.map((x) => <option key={x.key} value={x.key}>{t(x.label)}</option>)}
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
                                <button type="button" className="btn-outline btn-xs" aria-label={t('Remove this condition')} onClick={() => onChange(rules.filter((_, n) => n !== i), match)}><Icon name="X" size={14} /></button>
                            </div>
                        );
                    })}
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-4">
                    <button type="button" className="btn-outline btn-xs" disabled={rules.length >= 20} onClick={() => onChange([...rules, freshRule(fields[0])], match)}><Icon name="Plus" size={14} /> {t('Another condition')}</button>
                    {rules.length > 1 && ['all', 'any'].map((m) => (
                        <label key={m} className="inline-flex items-center gap-2 text-sm">
                            <input type="radio" name={`${id}m`} className="accent-(--o-primary)" checked={match === m} onChange={() => onChange(rules, m)} /> {t(m === 'all' ? 'All have to fit' : 'One is enough')}
                        </label>
                    ))}
                </div>
        </>
    );
}
