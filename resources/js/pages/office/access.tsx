import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Accounts } from '@/components/office/accounts';
import { ActivityList } from '@/components/office/activity-list';
import { FormDialog } from '@/components/office/form';
import { ActionButton, Avatar, Empty, PageHeader, Panel, Status, Tabs } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { OfficeActivity } from '@/types/office';

type Module = { key: string; label: string; icon: IconName; open: string | null; permissions: { name: string; label: string }[] };
type Role = { id: number; name: string; permissions: string[]; people: number; own: boolean };
type Member = { id: number; name: string; email: string; job_title: string | null; department: string | null; role: string | null; custom: boolean; permissions: string[]; active: boolean; waiting: boolean };
type Props = { modules: Module[]; roles: Role[]; people: Member[]; history: OfficeActivity[]; admin: boolean };
type View = 'people' | 'roles' | 'history';

const row = (on: boolean) => cn('flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left', on ? 'bg-(--o-tint) font-medium' : 'hover:bg-(--o-tint)');

export default function Access({ modules, roles, people, history, admin }: Props) {
    const { user } = usePage().props.auth;
    const given = Number(new URLSearchParams(usePage().url.split('?')[1]).get('person'));
    const [view, setView] = useState<View>('people');
    const [personId, setPersonId] = useState(given || people[0]?.id);
    const [roleId, setRoleId] = useState(roles.find((r) => r.name === 'Staff')?.id ?? roles[0]?.id);
    const [query, setQuery] = useState('');
    const person = people.find((p) => p.id === personId);
    const role = roles.find((r) => r.id === roleId);
    const shown = people.filter((p) => [p.name, p.email, p.role, p.department].join(' ').toLowerCase().includes(query.toLowerCase()));

    return (
        <>
            <PageHeader title={t('Access')} subtitle={t('Who may open which module, and what they may do there')} icon="ShieldCheck">
                {view === 'roles' && admin && (
                    <FormDialog
                        trigger={t('New role')}
                        icon="Plus"
                        title={t('New role')}
                        fields={[
                            { name: 'name', label: 'Name', required: true, placeholder: 'Store keeper' },
                            { name: 'from', label: 'Start from', type: 'select', options: roles.filter((r) => r.name !== 'Admin').map((r) => ({ id: r.name, name: t(r.name) })) },
                        ]}
                        initial={{ from: 'Staff' }}
                        action="/office/access/roles"
                    />
                )}
            </PageHeader>
            <Accounts />
            <Tabs<View>
                name={t('Access')}
                active={view}
                onChange={setView}
                className="mb-5"
                items={[
                    { key: 'people', label: 'People', icon: 'Users' },
                    { key: 'roles', label: 'Roles', icon: 'IdentificationCard' },
                    { key: 'history', label: 'History', icon: 'Clock' },
                ]}
            />
            {view === 'history' && <Panel title={t('Changes to access')} icon="Clock">{history.length ? <ActivityList items={history} /> : <Empty icon="Clock" message={t('No changes yet.')} />}</Panel>}
            {view === 'people' && (
                <div className="grid items-start gap-5 lg:grid-cols-[300px_1fr]">
                    <div className="card">
                        <input type="search" className="form-input mb-3" placeholder={t('Search')} aria-label={t('Search')} value={query} onChange={(e) => setQuery(e.target.value)} />
                        <ul className="max-h-72 space-y-0.5 overflow-y-auto lg:max-h-[68vh]">
                            {shown.map((p) => (
                                <li key={p.id}>
                                    <button type="button" className={row(p.id === personId)} aria-pressed={p.id === personId} onClick={() => setPersonId(p.id)}>
                                        <Avatar name={p.name} />
                                        <span className="min-w-0">
                                            <span className="block truncate">{p.name}</span>
                                            <span className="block truncate text-xs font-normal text-(--o-muted)">{p.active ? [t(p.role ?? '–'), p.custom && t('changed')].filter(Boolean).join(', ') : t('Cannot sign in')}</span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                    {person && <PersonAccess key={`${person.id}-${person.role}-${person.custom}-${person.active}-${person.permissions.join()}`} person={person} modules={modules} roles={roles} admin={admin} self={person.id === user.id} />}
                </div>
            )}
            {view === 'roles' && (
                <div className="grid items-start gap-5 lg:grid-cols-[300px_1fr]">
                    <ul className="card space-y-0.5">
                        {roles.map((r) => (
                            <li key={r.id}>
                                <button type="button" className={row(r.id === roleId)} aria-pressed={r.id === roleId} onClick={() => setRoleId(r.id)}>
                                    <span className="min-w-0 flex-1 truncate">{t(r.name)}</span>
                                    <span className="text-xs font-normal text-(--o-muted)">{r.people === 1 ? t('1 person') : t(':count people', { count: r.people })}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    {role && <RoleAccess key={`${role.id}-${role.permissions.join()}`} role={role} modules={modules} admin={admin} />}
                </div>
            )}
        </>
    );
}

function RoleAccess({ role, modules, admin }: { role: Role; modules: Module[]; admin: boolean }) {
    const form = useForm({ permissions: role.permissions });
    const locked = role.name === 'Admin' || !admin;
    const url = `/office/access/roles/${role.id}`;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="card min-w-0">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="card-title">{t(role.name)}</h2>
                    <p className="text-xs text-(--o-muted)">
                        {role.name === 'Admin' ? t('Administrators always have everything.') : admin ? t('A change applies at once to everybody with this role.') : t('Only an administrator can change roles.')}
                    </p>
                </div>
                {admin && role.own && <ActionButton href={url} method="delete" icon="Trash" confirm={t('Remove this role?')}>{t('Remove role')}</ActionButton>}
            </div>
            <Modules modules={modules} value={form.data.permissions} onChange={(v) => form.setData('permissions', v)} disabled={locked} />
            {!locked && <Save errors={form.errors} busy={form.processing} />}
        </form>
    );
}

function PersonAccess({ person: p, modules, roles, admin, self }: { person: Member; modules: Module[]; roles: Role[]; admin: boolean; self: boolean }) {
    const form = useForm({ role: p.role ?? 'Staff', custom: p.custom, active: p.active, permissions: p.permissions });
    const ofRole = (name: string) => roles.find((r) => r.name === name)?.permissions ?? [];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/office/access/people/${p.id}`, { preserveScroll: true });
    };
    // Choosing a role starts again from what the role gives.
    const setRole = (name: string) => form.setData((d) => ({ ...d, role: name, custom: name === 'Admin' ? false : d.custom, permissions: ofRole(name) }));

    return (
        <form onSubmit={submit} className="card min-w-0">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="card-title">{p.name}</h2>
                    <p className="text-xs break-words text-(--o-muted)">{[p.job_title, p.department, p.email].filter(Boolean).join(' · ')}</p>
                </div>
                <span className="inline-flex flex-wrap items-center gap-2">
                    <Status value={p.active ? 'active' : 'inactive'} />
                    {p.waiting && <span className="badge badge-warning">{t('Has not chosen a password')}</span>}
                    {!self && <ActionButton href={`/office/access/people/${p.id}/password`} icon="Key" confirm={t('Make a new first password for :name? The old one stops working and the person is signed out.', { name: p.name })}>{t('New password')}</ActionButton>}
                </span>
            </div>
            {self && <p className="mb-4 rounded-2xl bg-(--o-tint) px-4 py-3">{t('You cannot change your own access. Ask another administrator.')}</p>}
            <fieldset disabled={self} className="mb-5 grid gap-4 sm:grid-cols-2">
                <label className="block">
                    <span className="form-label block">{t('Role')}</span>
                    <select className="form-select" value={form.data.role} onChange={(e) => setRole(e.target.value)}>
                        {roles.filter((r) => admin || r.name !== 'Admin' || p.role === 'Admin').map((r) => <option key={r.id} value={r.name}>{t(r.name)}</option>)}
                    </select>
                </label>
                <div className="space-y-2.5 sm:pt-6">
                    <label className="flex items-center gap-2.5">
                        <input type="checkbox" className="size-4 accent-(--o-primary)" checked={form.data.custom} disabled={form.data.role === 'Admin'} onChange={(e) => form.setData((d) => ({ ...d, custom: e.target.checked, permissions: e.target.checked ? d.permissions : ofRole(d.role) }))} />
                        {t('Choose modules for this person alone')}
                    </label>
                    <label className="flex items-center gap-2.5">
                        <input type="checkbox" className="size-4 accent-(--o-primary)" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />
                        {t('Can sign in')}
                    </label>
                </div>
            </fieldset>
            <Modules modules={modules} value={form.data.permissions} onChange={(v) => form.setData('permissions', v)} disabled={self || !form.data.custom} />
            {!self && <Save errors={form.errors} busy={form.processing} />}
        </form>
    );
}

function Save({ errors, busy }: { errors: Partial<Record<string, string>>; busy: boolean }) {
    return (
        <>
            {Object.values(errors).map((e) => <p key={e} role="alert" className="mt-4 text-xs text-(--o-danger)">{e}</p>)}
            <button type="submit" className="btn-primary mt-5" disabled={busy}>{busy ? t('Saving…') : t('Save access')}</button>
        </>
    );
}

/** Every module of the office. Nobody works in a module that is closed for them, so closing it takes away the rest too. */
function Modules({ modules, value, onChange, disabled }: { modules: Module[]; value: string[]; onChange: (value: string[]) => void; disabled: boolean }) {
    const set = (m: Module, name: string, on: boolean) => {
        const all = m.permissions.map((p) => p.name);

        if (on) {
            onChange([...new Set([...value, name, ...(m.open ? [m.open] : [])])]);
        } else {
            onChange(value.filter((v) => v !== name && !(name === m.open && all.includes(v))));
        }
    };
    const box = 'mt-0.5 size-4 shrink-0 accent-(--o-primary)';

    return (
        <fieldset disabled={disabled} className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
            <legend className="sr-only">{t('Modules')}</legend>
            {modules.map((m) => {
                const open = m.open ? value.includes(m.open) : m.permissions.some((p) => value.includes(p.name));

                return (
                    <div key={m.key} className={cn('rounded-2xl border p-3.5', open ? 'border-(--o-primary)' : 'border-(--o-border)')}>
                        <label className="flex items-center gap-2.5 font-medium">
                            <Icon name={m.icon} size={20} className={open ? 'text-(--o-primary)' : 'text-(--o-muted)'} />
                            <span className="min-w-0 flex-1">{t(m.label)}</span>
                            {m.open && <input type="checkbox" className={box} aria-label={t('Open :module', { module: t(m.label) })} checked={open} onChange={(e) => set(m, m.open!, e.target.checked)} />}
                        </label>
                        {m.permissions.length > 0 && (
                            <ul className="mt-2.5 space-y-2 border-t border-(--o-border) pt-2.5 text-[13px]">
                                {m.permissions.map((p) => (
                                    <li key={p.name}>
                                        <label className="flex items-start gap-2.5">
                                            <span className="min-w-0 flex-1">{t(p.label)}</span>
                                            <input type="checkbox" className={box} checked={value.includes(p.name)} onChange={(e) => set(m, p.name, e.target.checked)} />
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                );
            })}
        </fieldset>
    );
}
