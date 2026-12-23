import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { AnswerButtons, MeetingDialog, MeetingsNav, NewMeeting, hourFrom, hourRange, lanes, minutesOn } from '@/components/office/meetings';
import type { ActionPoint } from '@/components/office/meetings';
import { ActionButton, DataTable, PageHeader, Pagination, Panel } from '@/components/office/ui';
import { formatDate, formatDateTime, formatTime, isoDate, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Meeting, Option, Paginated, Room } from '@/types/office';

type Props = { week: string; search: string; meetings: Meeting[]; waiting: (Meeting & { more: number })[]; actions: ActionPoint[]; list: Paginated<Meeting>; rooms: Room[]; users: Option[] };

const shift = (day: string, by: number) => {
    const d = new Date(`${day}T00:00`);
    d.setDate(d.getDate() + by);

    return toLocalInput(d.toISOString()).slice(0, 10);
};

export default function Meetings({ week, search, meetings, waiting, actions, list, rooms, users }: Props) {
    const [text, setText] = useState(search);
    const [slot, setSlot] = useState<{ starts_at: string; ends_at: string } | null>(null);
    const go = (to: string) => router.get('/office/meetings', { week: to, ...(search && { search }) }, { preserveScroll: true, preserveState: true });
    const find = (e: FormEvent) => {
        e.preventDefault();
        router.get('/office/meetings', { week, ...(text && { search: text }) }, { preserveScroll: true, preserveState: true });
    };
    const today = isoDate();

    return (
        <>
            <PageHeader title={t('Meetings')} subtitle={t('Your week, invitations, and what was agreed')} icon="VideoCamera">
                <NewMeeting rooms={rooms} users={users} />
            </PageHeader>
            <MeetingsNav />
            {(waiting.length > 0 || actions.length > 0) && (
                <div className="mb-5 grid items-start gap-5 xl:grid-cols-2">
                    {waiting.length > 0 && (
                        <Panel title={t('Are you coming?')} icon="CalendarCheck">
                            <ul className="divide-y divide-(--o-border)">
                                {waiting.map((m) => (
                                    <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <span className="min-w-0">
                                            <Link href={`/office/meetings/${m.id}`} className="font-medium hover:underline">{m.title}</Link>
                                            <span className="block text-xs text-(--o-muted)">{[formatDateTime(m.starts_at), m.more > 0 && t('and :n later ones', { n: m.more }), m.room?.name, m.organizer.name].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        <AnswerButtons meeting={m.id} following={m.more > 0} />
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                    {actions.length > 0 && (
                        <Panel title={t('My action points')} icon="ListChecks">
                            <ul className="divide-y divide-(--o-border)">
                                {actions.map((a) => (
                                    <li key={a.id} className="flex items-center justify-between gap-3 py-3">
                                        <span className="min-w-0">
                                            <span className="block font-medium">{a.title}</span>
                                            <span className="text-xs text-(--o-muted)">
                                                {a.meeting?.title}
                                                {a.due_on && <span className={cn(a.due_on < today && 'font-medium text-(--o-danger)')}> · {t('due :date', { date: formatDate(a.due_on) })}</span>}
                                            </span>
                                        </span>
                                        {a.task_id ? (
                                            <Link href={`/office/tasks/${a.task_id}`} className="btn-outline btn-xs">{t('Open task')}</Link>
                                        ) : (
                                            <ActionButton href={`/office/meetings/actions/${a.id}/toggle`} icon="Check">{t('Done')}</ActionButton>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </div>
            )}
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <button type="button" className="page-btn" aria-label={t('Previous week')} onClick={() => go(shift(week, -7))}><Icon name="CaretLeft" /></button>
                <span className="min-w-52 text-center font-semibold">{formatDate(week)} – {formatDate(shift(week, 6))}</span>
                <button type="button" className="page-btn" aria-label={t('Next week')} onClick={() => go(shift(week, 7))}><Icon name="CaretRight" /></button>
                <button type="button" className="btn-outline btn-xs" onClick={() => go(today)}>{t('This week')}</button>
                <span className="text-xs text-(--o-muted)">{t('Click a free hour to plan a meeting.')}</span>
            </div>
            <Week week={week} meetings={meetings} today={today} onPick={(day, minutes) => setSlot(hourFrom(day, minutes))} />
            {slot && <MeetingDialog open onClose={() => setSlot(null)} rooms={rooms} users={users} initial={slot} />}
            <div className="mt-7 mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-base font-semibold">{t('All meetings')}</h2>
                <form onSubmit={find}>
                    <input type="search" className="form-input w-64!" placeholder={t('Title, agenda or minutes')} aria-label={t('Search')} value={text} onChange={(e) => setText(e.target.value)} />
                </form>
            </div>
            <DataTable
                rows={list.data}
                icon="CalendarBlank"
                empty={search ? t('No meeting fits.') : t('No meetings yet.')}
                columns={[
                    { label: 'Meeting', cell: (m) => <Link href={`/office/meetings/${m.id}`} className="font-medium hover:underline">{m.title}{m.series && <Icon name="ArrowClockwise" className="ml-1.5 inline" label={t('Repeats')} />}</Link> },
                    { label: 'When', cell: (m) => <>{formatDate(m.starts_at)}<span className="block text-xs text-(--o-muted)">{formatTime(m.starts_at)} – {formatTime(m.ends_at)}</span></> },
                    { label: 'Where', cell: (m) => m.room?.name ?? (m.link ? t('Online') : '–') },
                    { label: 'Organizer', cell: (m) => m.organizer.name },
                    { label: 'People', cell: (m) => t(':yes of :all coming', { yes: m.attendees.filter((a) => a.pivot.answer === 'yes').length, all: m.attendees.length }) },
                    { label: 'Minutes', cell: (m) => (m.minutes ? <span className="badge badge-success">{t('Written')}</span> : new Date(m.ends_at) < new Date() ? <span className="badge badge-gray">{t('None')}</span> : '–') },
                ]}
            />
            <Pagination page={list} />
        </>
    );
}

const HOUR = 52;

function Week({ week, meetings, today, onPick }: { week: string; meetings: Meeting[]; today: string; onPick: (day: string, minutes: number) => void }) {
    const days = Array.from({ length: 7 }, (_, i) => shift(week, i)).map((day) => ({
        day,
        items: lanes(
            meetings.flatMap((m) => {
                const part = minutesOn(day, m.starts_at, m.ends_at);

                return part ? [{ ...part, meeting: m }] : [];
            }),
        ),
    }));
    const hours = hourRange(days.flatMap((d) => d.items));

    return (
        <div className="overflow-x-auto rounded-(--o-radius-card) border border-(--o-border) bg-white">
            <div className="grid min-w-[820px] grid-cols-[56px_repeat(7,1fr)]">
                <div className="border-b border-(--o-border) bg-(--o-tint)" />
                {days.map(({ day }) => (
                    <div key={day} className={cn('border-b border-l border-(--o-border) bg-(--o-tint) px-2 py-2.5 text-xs font-semibold text-(--o-muted)', day === today && 'text-(--o-primary-dark)')}>
                        {new Date(`${day}T00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}
                    </div>
                ))}
                <div>
                    {hours.map((h) => (
                        <div key={h} style={{ height: HOUR }} className="pt-1 pr-2 text-right text-xs text-(--o-muted)">{String(h).padStart(2, '0')}:00</div>
                    ))}
                </div>
                {days.map(({ day, items }) => (
                    <div key={day} className={cn('relative border-l border-(--o-border)', day === today && 'bg-(--o-tint)')}>
                        {hours.map((h) => (
                            <button key={h} type="button" style={{ height: HOUR }} aria-label={t('New meeting on :date at :time', { date: formatDate(day), time: `${h}:00` })} className="block w-full border-b border-(--o-border) hover:bg-(--o-primary-light)" onClick={() => onPick(day, h * 60)} />
                        ))}
                        {items.map(({ meeting: m, from, to, lane, of }) => (
                            <Link
                                key={m.id}
                                href={`/office/meetings/${m.id}`}
                                title={`${m.title}, ${formatTime(m.starts_at)} – ${formatTime(m.ends_at)}`}
                                style={{ top: ((from - hours[0] * 60) / 60) * HOUR + 1, height: Math.max(22, ((to - from) / 60) * HOUR - 3), left: `calc(${(lane / of) * 100}% + 2px)`, width: `calc(${100 / of}% - 4px)` }}
                                className="absolute overflow-hidden rounded-lg border-l-3 border-(--o-primary) bg-(--o-primary-light) px-1.5 py-0.5 text-xs text-(--o-primary-dark) hover:underline"
                            >
                                <span className="block truncate font-medium">{m.title}</span>
                                <span className="block truncate">{[formatTime(m.starts_at), m.room?.name].filter(Boolean).join(' · ')}</span>
                            </Link>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}
