import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { MeetingDialog, MeetingsNav, hourFrom, hourRange, minutesOn } from '@/components/office/meetings';
import { ActionButton, Empty, PageHeader } from '@/components/office/ui';
import { formatDate, formatTime, isoDate, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Room } from '@/types/office';

type Booking = { id: number; room_id: number; starts_at: string; ends_at: string; organizer: string; title: string | null };

const fields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'capacity', label: 'Seats', type: 'number', min: '1', half: true },
    { name: 'location', label: 'Location', half: true },
];

export default function Rooms({ date, bookings, rooms, users }: { date: string; bookings: Booking[]; rooms: Room[]; users: Option[] }) {
    const manage = usePage().props.auth.can.includes('office.manage');
    const [slot, setSlot] = useState<{ starts_at: string; ends_at: string; room_id: number } | null>(null);
    const go = (day: string) => day && router.get('/office/meetings/rooms', { date: day }, { preserveScroll: true });
    const move = (by: number) => {
        const d = new Date(`${date}T00:00`);
        d.setDate(d.getDate() + by);
        go(toLocalInput(d.toISOString()).slice(0, 10));
    };
    const items = bookings.flatMap((b) => {
        const part = minutesOn(date, b.starts_at, b.ends_at);

        return part ? [{ ...b, ...part }] : [];
    });
    const hours = hourRange(items);
    const total = hours.length * 60;

    return (
        <>
            <PageHeader title={t('Rooms')} subtitle={t('Which room is free, and who has booked it')} icon="Buildings">
                {manage && <FormDialog trigger={t('Add room')} icon="Plus" title={t('Add room')} fields={fields} action="/office/rooms" />}
            </PageHeader>
            <MeetingsNav />
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <button type="button" className="page-btn" aria-label={t('Previous day')} onClick={() => move(-1)}><Icon name="CaretLeft" /></button>
                <input type="date" className="form-input w-auto!" aria-label={t('Day')} value={date} onChange={(e) => go(e.target.value)} />
                <button type="button" className="page-btn" aria-label={t('Next day')} onClick={() => move(1)}><Icon name="CaretRight" /></button>
                <button type="button" className="btn-outline btn-xs" onClick={() => go(isoDate())}>{t('Today')}</button>
                <span className="text-xs text-(--o-muted)">{t('Click a free hour to book the room.')}</span>
            </div>
            {rooms.length === 0 ? (
                <div className="card"><Empty icon="Buildings" message={t('No rooms yet.')} /></div>
            ) : (
                <div className="overflow-x-auto rounded-(--o-radius-card) border border-(--o-border) bg-white">
                    <div className="min-w-[900px]">
                        <div className="flex bg-(--o-tint) text-xs text-(--o-muted)">
                            <div className="w-56 shrink-0 px-4 py-2.5 font-semibold">{t('Room')}</div>
                            {hours.map((h) => <div key={h} className="flex-1 border-l border-(--o-border) px-1.5 py-2.5">{String(h).padStart(2, '0')}:00</div>)}
                        </div>
                        {rooms.map((r) => (
                            <div key={r.id} className="flex border-t border-(--o-border)">
                                <div className="flex w-56 shrink-0 items-center justify-between gap-2 px-4 py-3">
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{r.name}</span>
                                        <span className="block truncate text-xs text-(--o-muted)">{[r.capacity && t(':n seats', { n: r.capacity }), r.location].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    {manage && (
                                        <span className="inline-flex shrink-0 gap-1">
                                            <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit room')} fields={fields} initial={{ name: r.name, capacity: r.capacity, location: r.location }} action={`/office/rooms/${r.id}`} method="put" />
                                            <ActionButton href={`/office/rooms/${r.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this room? Its meetings stay, without a room.')} />
                                        </span>
                                    )}
                                </div>
                                <div className="relative flex min-h-16 flex-1">
                                    {hours.map((h) => (
                                        <button key={h} type="button" aria-label={t('Book :room at :time', { room: r.name, time: `${h}:00` })} className="flex-1 border-l border-(--o-border) hover:bg-(--o-primary-light)" onClick={() => setSlot({ ...hourFrom(date, h * 60), room_id: r.id })} />
                                    ))}
                                    {items.filter((b) => b.room_id === r.id).map((b) => {
                                        const style = { left: `calc(${((b.from - hours[0] * 60) / total) * 100}% + 2px)`, width: `calc(${((b.to - b.from) / total) * 100}% - 4px)` };
                                        const time = `${formatTime(b.starts_at)} – ${formatTime(b.ends_at)}`;
                                        const body = <><span className="block truncate font-medium">{b.title ?? t('Booked')}</span><span className="block truncate">{b.organizer}</span></>;
                                        const css = 'absolute inset-y-1.5 overflow-hidden rounded-lg px-2 py-1.5 text-xs';

                                        return b.title ? (
                                            <Link key={b.id} href={`/office/meetings/${b.id}`} title={`${b.title}, ${time}`} style={style} className={`${css} bg-(--o-primary) text-white`}>{body}</Link>
                                        ) : (
                                            <span key={b.id} title={`${t('Booked')}, ${b.organizer}, ${time}`} style={style} className={`${css} bg-(--o-border) text-(--o-text)`}>{body}</span>
                                        );
                                    })}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}
            <p className="mt-2 text-xs text-(--o-muted)">{formatDate(date)}. {t('What a meeting is about is shown only to the people in it.')}</p>
            {slot && <MeetingDialog open onClose={() => setSlot(null)} rooms={rooms} users={users} initial={slot} />}
        </>
    );
}
