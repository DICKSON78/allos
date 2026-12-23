import { DialogForm } from '@/components/office/form';
import { SystemNav } from '@/components/office/system';
import { ActionButton, DataTable, PageHeader, Panel, Status } from '@/components/office/ui';
import { usePage } from '@inertiajs/react';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

type Person = { id: number; name: string; email: string; role: string | null; has: boolean; needs: boolean; last: string | null; sessions: number };

export default function Security({ rule, people }: { rule: string; people: Person[] }) {
    const { user, can } = usePage().props.auth;
    const missing = people.filter((p) => p.needs && !p.has).length;

    return (
        <>
            <PageHeader title={t('Security')} subtitle={missing ? t('Still without a phone code: :count', { count: missing }) : t('How people sign in')} icon="LockSimple" />
            <SystemNav />
            <Panel title={t('Code from the phone')} icon="DeviceMobile" className="mb-5">
                <p className="mb-4 max-w-2xl text-(--o-muted)">{t('A stolen password is not enough when a sign-in also needs a code from an app on the phone. People who need it set it up at their next page, before anything else opens.')}</p>
                <div className="max-w-md">
                    <DialogForm
                        fields={[
                            {
                                name: 'two_factor',
                                label: 'Who has to use it',
                                type: 'select',
                                options: [
                                    { id: 'sensitive', name: t('People with access to money, pay, staff files or accounts') },
                                    { id: 'everybody', name: t('Everybody') },
                                    { id: 'nobody', name: t('Nobody has to, but everybody may') },
                                ],
                            },
                        ]}
                        initial={{ two_factor: rule }}
                        action="/office/system/security"
                        method="put"
                        onDone={() => {}}
                    />
                </div>
            </Panel>
            <DataTable
                rows={people}
                icon="Users"
                empty={t('Nobody here yet.')}
                columns={[
                    {
                        label: 'Person',
                        cell: (p) => (
                            <>
                                <span className="font-medium">{p.name}</span>
                                <span className="block text-xs text-(--o-muted)">{p.email}</span>
                            </>
                        ),
                    },
                    { label: 'Role', cell: (p) => (p.role ? t(p.role) : '–') },
                    { label: 'Phone code', cell: (p) => (p.has ? <Status value="active" /> : p.needs ? <Status value="missing" /> : t('Not used')) },
                    { label: 'Last sign-in', cell: (p) => formatDateTime(p.last?.replace(' ', 'T')) },
                    { label: 'Signed in now', cell: (p) => (p.sessions === 1 ? t('1 device') : t(':count devices', { count: p.sessions })) },
                    {
                        label: 'Actions',
                        cell: (p) =>
                            p.id !== user.id &&
                            can.includes('users.manage') && (
                                <div className="flex justify-end gap-2">
                                    {p.has && <ActionButton href={`/office/system/security/${p.id}/two-factor`} method="delete" icon="DeviceMobile" confirm={t('Remove the phone code of :name? Do this only when you are sure that it is really this person who lost the phone.', { name: p.name })}>{t('Lost phone')}</ActionButton>}
                                    {p.sessions > 0 && <ActionButton href={`/office/system/security/${p.id}/sessions`} method="delete" icon="SignOut" confirm={t('Sign :name out on every device?', { name: p.name })}>{t('Sign out')}</ActionButton>}
                                </div>
                            ),
                    },
                ]}
            />
        </>
    );
}
