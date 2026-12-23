import { usePage, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { answers, visitorFields } from '@/components/office/reception';
import type { Parcel, PhoneMessage, Visitor } from '@/components/office/reception';
import { ActionButton, DataTable, Empty, PageHeader, Panel, Tabs } from '@/components/office/ui';
import { formatDateTime, formatTime, toLocalInput } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type View = 'visitors' | 'messages' | 'parcels';
type Props = { here: Visitor[]; expected: Visitor[]; past: Visitor[]; messages: PhoneMessage[]; parcels: Parcel[] };

const detail = (v: Visitor) => [v.organization, v.phone, v.purpose, v.people > 1 && t(':count people', { count: v.people })].filter(Boolean).join(' · ');

export default function Mine({ here, expected, past, messages, parcels }: Props) {
    const given = new URLSearchParams(usePage().url.split('?')[1]).get('view');
    const [view, setView] = useState<View>(given === 'messages' || given === 'parcels' ? given : 'visitors');
    usePoll(30000);
    const count = (n: number) => (n ? ` (${n})` : '');

    return (
        <>
            <PageHeader title={t('My visitors and mail')} subtitle={t('What the reception has for you')} icon="IdentificationCard">
                <FormDialog trigger={t('Announce visitor')} icon="Plus" title={t('Announce a visitor')} subtitle={t('The reception expects your guest and tells you when they arrive.')} fields={visitorFields()} initial={{ people: 1 }} action="/office/visitors" />
            </PageHeader>
            {here.map((v) => (
                <section key={v.id} className="card mb-5 border-(--o-primary)!">
                    <p className="flex flex-wrap items-center gap-2.5 text-base font-semibold"><Icon name="IdentificationCard" size={22} className="text-(--o-primary)" /> {t(':name is at the reception since :time', { name: v.name, time: formatTime(v.checked_in_at) })}</p>
                    <p className="mt-1 text-(--o-muted)">{detail(v)}</p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {(Object.keys(answers) as (keyof typeof answers)[]).map((a) => (
                            <ActionButton key={a} href={`/office/visitors/${v.id}/answer`} data={{ answer: a }} icon={a === 'coming' ? 'Check' : a === 'wait' ? 'Hourglass' : 'X'} variant={v.answer === a ? 'primary' : 'outline'}>
                                {t({ coming: 'I am coming', wait: 'Please wait', busy: 'I cannot meet now' }[a])}
                            </ActionButton>
                        ))}
                        <FormDialog trigger={t('With a note')} icon="ChatCircleText" small variant="outline" title={t('Tell the reception')} fields={[{ name: 'answer', label: 'Answer', type: 'select', options: Object.entries(answers).map(([id, name]) => ({ id, name: t(name) })) }, { name: 'note', label: 'Note', placeholder: t('Back in 10 minutes') }]} initial={{ answer: v.answer ?? 'wait', note: v.answer_note }} action={`/office/visitors/${v.id}/answer`} submit="Send" />
                    </div>
                </section>
            ))}
            <Tabs<View>
                name={t('My visitors and mail')}
                active={view}
                onChange={setView}
                className="mb-5"
                items={[
                    { key: 'visitors', label: `${t('Visitors')}${count(expected.length)}`, icon: 'Users' },
                    { key: 'messages', label: `${t('Messages')}${count(messages.filter((m) => !m.done_at).length)}`, icon: 'PhoneCall' },
                    { key: 'parcels', label: `${t('Letters and parcels')}${count(parcels.filter((p) => !p.done_at).length)}`, icon: 'Package' },
                ]}
            />
            {view === 'visitors' && (
                <>
                    <DataTable
                        rows={expected}
                        empty={t('You are not expecting anybody.')}
                        icon="Users"
                        columns={[
                            { label: 'Visitor', cell: (v) => <><span className="font-medium">{v.name}</span><span className="block text-xs text-(--o-muted)">{detail(v)}</span></> },
                            { label: 'Expected', cell: (v) => formatDateTime(v.expected_at) },
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (v) => (
                                    <span className="inline-flex gap-1.5">
                                        <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit visitor')} fields={visitorFields()} initial={{ name: v.name, organization: v.organization, phone: v.phone, email: v.email, purpose: v.purpose, people: v.people, expected_at: toLocalInput(v.expected_at) }} action={`/office/visitors/${v.id}`} method="put" />
                                        <ActionButton href={`/office/visitors/${v.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this visitor from the list?')} />
                                    </span>
                                ),
                            },
                        ]}
                    />
                    {past.length > 0 && (
                        <>
                            <h2 className="mt-6 mb-3 text-sm font-semibold">{t('Earlier visits')}</h2>
                            <DataTable
                                rows={past}
                                empty=""
                                columns={[
                                    { label: 'Visitor', cell: (v) => <><span className="font-medium">{v.name}</span><span className="block text-xs text-(--o-muted)">{detail(v)}</span></> },
                                    { label: 'In', cell: (v) => formatDateTime(v.checked_in_at) },
                                    { label: 'Out', cell: (v) => formatTime(v.checked_out_at) },
                                ]}
                            />
                        </>
                    )}
                </>
            )}
            {view === 'messages' && (
                <Panel title={t('Messages')} icon="PhoneCall">
                    {messages.length === 0 && <Empty icon="PhoneCall" message={t('No messages for you.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {messages.map((m) => (
                            <li key={m.id} className={cn('flex flex-wrap items-start gap-3 py-3.5', m.done_at && 'opacity-60')}>
                                <span className="min-w-52 flex-1">
                                    <span className="flex flex-wrap items-center gap-2 font-medium">
                                        {[m.caller, m.organization].filter(Boolean).join(', ')}
                                        {m.urgent && <span className="badge badge-danger">{t('Urgent')}</span>}
                                        {m.call_back && <span className="badge badge-warning">{t('Call back')}</span>}
                                    </span>
                                    <span className="mt-1 block break-words whitespace-pre-line">{m.body}</span>
                                    <span className="mt-1 block text-xs text-(--o-muted)">{[formatDateTime(m.created_at), m.taker?.name].filter(Boolean).join(' · ')}</span>
                                </span>
                                <span className="inline-flex gap-1.5">
                                    {m.phone && <a href={`tel:${m.phone.replaceAll(' ', '')}`} className="btn-outline btn-xs"><Icon name="Phone" size={14} /> {m.phone}</a>}
                                    <ActionButton href={`/office/visitors/messages/${m.id}/done`} icon={m.done_at ? 'ArrowUUpLeft' : 'Check'} variant={m.done_at ? 'outline' : 'primary'}>{m.done_at ? t('Open again') : t('Done')}</ActionButton>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            {view === 'parcels' && (
                <DataTable
                    rows={parcels}
                    empty={t('No letters or parcels.')}
                    icon="Package"
                    columns={[
                        { label: 'What', cell: (p) => <><span className="font-medium">{label(p.kind)}</span><span className="block text-xs text-(--o-muted)">{p.description}</span></> },
                        { label: 'From / to', cell: (p) => <>{p.direction === 'in' ? t('From :name', { name: p.outside }) : t('To :name', { name: p.outside })}<span className="block text-xs text-(--o-muted)">{[p.courier, p.tracking].filter(Boolean).join(' · ')}</span></> },
                        { label: 'Logged', cell: (p) => formatDateTime(p.created_at) },
                        { label: 'Status', cell: (p) => (p.done_at ? <><span className="badge badge-success">{p.direction === 'in' ? t('Collected') : t('Sent')}</span><span className="block text-xs text-(--o-muted)">{[p.done_name, formatDateTime(p.done_at)].filter(Boolean).join(', ')}</span></> : <span className="badge badge-warning">{p.direction === 'in' ? [t('At the reception'), p.place].filter(Boolean).join(', ') : t('Waiting for the courier')}</span>) },
                    ]}
                />
            )}
        </>
    );
}
