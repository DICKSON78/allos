import { usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { ArrivalDialog, ReceptionNav, answers, messageFields, visitorFields } from '@/components/office/reception';
import type { Visitor } from '@/components/office/reception';
import { ActionButton, Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { formatTime, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/office';

type Props = {
    inside: Visitor[];
    expected: Visitor[];
    meetings: { id: number; starts_at: string; ends_at: string; room: string; organizer: string; guests: number }[];
    rooms: { id: number; name: string; location: string | null; busy_until: string | null; next_at: string | null }[];
    counts: { people: number; today: number; messages: number; parcels: number };
    badge: string;
    idTypes: string[];
    users: Option[];
};

export default function Desk({ inside, expected, meetings, rooms, counts, badge, idTypes, users }: Props) {
    const [arrival, setArrival] = useState<{ visitor: Visitor | null } | null>(null);
    // Two people may work at the desk, and hosts answer from their own place.
    usePoll(15000, { only: ['inside', 'expected', 'meetings', 'rooms', 'counts', 'badge'] });

    return (
        <>
            <PageHeader title={t('Reception')} subtitle={t('Guests, calls, letters and who is in the office')} icon="Headset">
                <a href="/office/reception/inside" target="_blank" rel="noopener" className="btn-outline"><Icon name="ShieldCheck" size={16} /> {t('Emergency list')}</a>
                <FormDialog trigger={t('Take a message')} icon="PhoneCall" variant="outline" title={t('Take a message')} fields={messageFields(users)} action="/office/reception/messages" submit="Send" />
                <FormDialog trigger={t('Announce visitor')} icon="CalendarBlank" variant="outline" title={t('Announce a visitor')} fields={visitorFields(users)} initial={{ people: 1 }} action="/office/visitors" />
                <button type="button" className="btn-primary" onClick={() => setArrival({ visitor: null })}><Icon name="SignIn" size={16} /> {t('New visitor')}</button>
            </PageHeader>
            <ReceptionNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Guests in the building')} value={counts.people} icon="Users" />
                <StatTile name={t('Guests today')} value={counts.today} icon="IdentificationCard" href="/office/reception/visits" />
                <StatTile name={t('Messages not read')} value={counts.messages} icon="PhoneCall" href="/office/reception/messages?open=1" />
                <StatTile name={t('Parcels waiting')} value={counts.parcels} icon="Package" href="/office/reception/parcels?open=1" />
            </div>
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('In the building')} icon="Users">
                        {inside.length === 0 && <Empty icon="Users" message={t('No guest in the building.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {inside.map((v) => (
                                <li key={v.id} className="flex flex-wrap items-center gap-3 py-3">
                                    <span className="grid h-11 min-w-11 place-items-center rounded-xl bg-(--o-tint) px-2 font-semibold text-(--o-primary-dark) tabular-nums" title={t('Badge')}>{v.badge ?? '–'}</span>
                                    <span className="min-w-40 flex-1">
                                        <Who visitor={v} />
                                        {v.answer && (
                                            <span className={cn('mt-0.5 flex items-center gap-1.5 text-xs font-medium', v.answer === 'busy' ? 'text-(--o-danger)' : 'text-(--o-primary-dark)')}>
                                                <Icon name={v.answer === 'coming' ? 'CheckCircle' : v.answer === 'wait' ? 'Hourglass' : 'XCircle'} /> {[t(answers[v.answer]), v.answer_note].filter(Boolean).join(': ')}
                                            </span>
                                        )}
                                    </span>
                                    <span className="text-xs text-(--o-muted)">{t('since :time', { time: formatTime(v.checked_in_at) })}</span>
                                    <span className="inline-flex gap-1.5">
                                        <a href={`/office/reception/visitors/${v.id}/badge`} target="_blank" rel="noopener" className="btn-outline btn-xs"><Icon name="IdentificationCard" size={14} /> {t('Badge')}</a>
                                        <ActionButton href={`/office/reception/visitors/${v.id}/out`} icon="SignOut">{t('Check out')}</ActionButton>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title={t('Expected')} icon="CalendarBlank">
                        {expected.length === 0 && <Empty icon="CalendarBlank" message={t('Nobody else is announced for today.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {expected.map((v) => {
                                const late = !!v.expected_at && new Date(v.expected_at).getTime() < Date.now() - 900_000;

                                return (
                                    <li key={v.id} className="flex flex-wrap items-center gap-3 py-3">
                                        <strong className={cn('w-11 text-center font-semibold tabular-nums', late && 'text-(--o-danger)')} title={late ? t('Late') : undefined}>{formatTime(v.expected_at)}</strong>
                                        <span className="min-w-40 flex-1"><Who visitor={v} /></span>
                                        <span className="inline-flex gap-1.5">
                                            <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit visitor')} fields={visitorFields(users)} initial={{ name: v.name, organization: v.organization, phone: v.phone, email: v.email, purpose: v.purpose, people: v.people, host_id: v.host_id, expected_at: toLocalInput(v.expected_at) }} action={`/office/visitors/${v.id}`} method="put" />
                                            <ActionButton href={`/office/visitors/${v.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this visitor from the list?')} />
                                            <button type="button" className="btn-primary btn-xs" onClick={() => setArrival({ visitor: v })}><Icon name="SignIn" size={14} /> {t('Check in')}</button>
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    </Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Meeting rooms now')} icon="Buildings">
                        {rooms.length === 0 && <Empty icon="Buildings" message={t('No rooms yet.')} />}
                        <ul className="space-y-3">
                            {rooms.map((r) => (
                                <li key={r.id} className="flex items-center justify-between gap-3">
                                    <span><span className="font-medium">{r.name}</span><span className="block text-xs text-(--o-muted)">{r.location}</span></span>
                                    <span className={`badge badge-${r.busy_until ? 'warning' : 'success'}`}>
                                        {r.busy_until ? t('Busy until :time', { time: formatTime(r.busy_until) }) : r.next_at ? t('Free until :time', { time: formatTime(r.next_at) }) : t('Free')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title={t('Meetings today')} icon="CalendarCheck">
                        {meetings.length === 0 && <Empty icon="CalendarCheck" message={t('No more meetings in the rooms today.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {meetings.map((m) => (
                                <li key={m.id} className="py-2.5">
                                    <strong className="font-medium tabular-nums">{formatTime(m.starts_at)} – {formatTime(m.ends_at)}</strong> · {m.room}
                                    <span className="block text-xs text-(--o-muted)">{[m.organizer, m.guests > 0 && t(':count guests', { count: m.guests })].filter(Boolean).join(' · ')}</span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>
            <ArrivalDialog open={!!arrival} visitor={arrival?.visitor ?? null} badge={badge} idTypes={idTypes} users={users} onClose={() => setArrival(null)} />
        </>
    );
}

function Who({ visitor: v }: { visitor: Visitor }) {
    return (
        <>
            <span className="font-medium">{v.name}</span>
            {v.people > 1 && <span className="text-(--o-muted)"> {t('and :count more', { count: v.people - 1 })}</span>}
            <span className="block text-xs text-(--o-muted)">
                {[v.organization, v.host && t('for :name', { name: v.host.name }), v.meeting?.room?.name, v.purpose, v.vehicle].filter(Boolean).join(' · ')}
            </span>
        </>
    );
}
