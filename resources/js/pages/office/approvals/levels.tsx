import { useForm } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ApprovalsNav, typeNames } from '@/components/office/approvals';
import { PageHeader, Panel } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Level = { name: string; kind: string; role?: string | null; user_id?: number | null; min_size?: number | null; signature?: boolean };
type Row = { name: string; kind: string; role: string; user_id: string; min_size: string; signature: boolean };
type Props = { types: string[]; units: Record<string, string>; usual: Record<string, Level[]>; levels: Record<string, Level[]>; roles: string[]; users: Option[] };

const row = (l: Level): Row => ({ name: l.name, kind: l.kind, role: l.role ?? '', user_id: String(l.user_id ?? ''), min_size: String(l.min_size ?? ''), signature: !!l.signature });

export default function Levels({ types, units, usual, levels, roles, users }: Props) {
    return (
        <>
            <PageHeader title={t('Approval levels')} subtitle={t('Who decides, one after the other, before something is approved')} icon="SlidersHorizontal" />
            <ApprovalsNav />
            <div className="card mb-5 grid gap-1.5 text-(--o-muted)">
                <p>{t('Without levels, one person with the permission decides. Nobody approves their own request, and nobody decides on two levels while somebody else can.')}</p>
                <p>{t('"From" keeps small requests short: the level is only asked from this size on. Amounts in other currencies than TZS pass every level.')}</p>
            </div>
            <div className="grid gap-5">
                {types.map((type) => (
                    <TypeLevels key={`${type}:${JSON.stringify(levels[type] ?? [])}`} type={type} unit={units[type]} usual={usual[type] ?? []} levels={levels[type] ?? []} roles={roles} users={users} />
                ))}
            </div>
        </>
    );
}

function TypeLevels({ type, unit, usual, levels, roles, users }: { type: string; unit?: string; usual: Level[]; levels: Level[]; roles: string[]; users: Option[] }) {
    const form = useForm({ levels: levels.map(row) });
    const errors = form.errors as Partial<Record<string, string>>;
    const rows = form.data.levels;
    const set = (i: number, change: Partial<Row>) => form.setData('levels', rows.map((r, n) => (n === i ? { ...r, ...change } : r)));
    const move = (i: number, by: number) => {
        const next = [...rows];
        [next[i], next[i + by]] = [next[i + by], next[i]];
        form.setData('levels', next);
    };

    return (
        <Panel
            title={t(typeNames[type] ?? type)}
            icon="CheckCircle"
            actions={
                <span className="inline-flex flex-wrap gap-1.5">
                    {rows.length === 0 && <button type="button" className="btn-outline btn-xs" onClick={() => form.setData('levels', usual.map(row))}>{t('Use the usual levels')}</button>}
                    <button type="button" className="btn-outline btn-xs" disabled={rows.length >= 6} onClick={() => form.setData('levels', [...rows, row({ name: '', kind: 'role' })])}><Icon name="Plus" size={14} />{t('Add level')}</button>
                </span>
            }
        >
            {rows.length === 0 && <p className="text-(--o-muted)">{t('One decision by whoever has the permission.')}</p>}
            <ol className="grid gap-3">
                {rows.map((r, i) => (
                    <li key={i} className="grid items-end gap-3 rounded-xl border border-(--o-border) p-3.5 sm:grid-cols-2 xl:grid-cols-[1.2fr_1.2fr_1.2fr_1fr_auto_auto]">
                        <label className="min-w-0">
                            <span className="form-label block">{t('Level :at', { at: i + 1 })}</span>
                            <input className="form-input" required maxLength={80} placeholder={t('Name')} value={r.name} onChange={(e) => set(i, { name: e.target.value })} />
                        </label>
                        <label className="min-w-0">
                            <span className="form-label block">{t('Who decides')}</span>
                            <select className="form-select" value={r.kind} onChange={(e) => set(i, { kind: e.target.value })}>
                                <option value="manager">{t('Manager of the person')}</option>
                                <option value="role">{t('A role')}</option>
                                <option value="user">{t('One person')}</option>
                                <option value="permission">{t('Anybody with the permission')}</option>
                            </select>
                        </label>
                        <span className="min-w-0">
                            {r.kind === 'role' && (
                                <label>
                                    <span className="form-label block">{t('Role')}</span>
                                    <select className="form-select" value={r.role} onChange={(e) => set(i, { role: e.target.value, name: r.name || e.target.value })}>
                                        <option value="">{t('Choose')}</option>
                                        {roles.map((x) => <option key={x}>{x}</option>)}
                                    </select>
                                </label>
                            )}
                            {r.kind === 'user' && (
                                <label>
                                    <span className="form-label block">{t('Person')}</span>
                                    <select className="form-select" value={r.user_id} onChange={(e) => set(i, { user_id: e.target.value })}>
                                        <option value="">{t('Choose')}</option>
                                        {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                                    </select>
                                </label>
                            )}
                        </span>
                        <span className="min-w-0">
                            {unit && (
                                <label>
                                    <span className="form-label block">{t('From (:unit)', { unit: t(unit) })}</span>
                                    <input className="form-input" inputMode="numeric" placeholder={t('Always')} value={r.min_size && Number(r.min_size).toLocaleString('en-US')} onChange={(e) => set(i, { min_size: e.target.value.replace(/\D/g, '') })} />
                                </label>
                            )}
                        </span>
                        <label className="flex items-center gap-2 pb-2.5"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={r.signature} onChange={(e) => set(i, { signature: e.target.checked })} /> {t('Signature')}</label>
                        <span className="inline-flex gap-1.5 pb-1">
                            <button type="button" className="btn-outline btn-xs" disabled={i === 0} aria-label={t('Earlier')} onClick={() => move(i, -1)}><Icon name="CaretUp" size={14} /></button>
                            <button type="button" className="btn-outline btn-xs" disabled={i === rows.length - 1} aria-label={t('Later')} onClick={() => move(i, 1)}><Icon name="CaretDown" size={14} /></button>
                            <button type="button" className="btn-outline btn-xs" aria-label={t('Remove')} onClick={() => form.setData('levels', rows.filter((_, n) => n !== i))}><Icon name="Trash" size={14} /></button>
                        </span>
                        {['name', 'kind', 'role', 'user_id', 'min_size'].map((f) => errors[`levels.${i}.${f}`]).filter(Boolean).map((e) => <p key={e} role="alert" className="text-xs text-(--o-danger) xl:col-span-6">{e}</p>)}
                    </li>
                ))}
            </ol>
            {form.isDirty && (
                <button type="button" className="btn-primary mt-4" disabled={form.processing} onClick={() => form.put(`/office/approvals/levels/${type}`, { preserveScroll: true })}>{t('Save levels')}</button>
            )}
        </Panel>
    );
}
