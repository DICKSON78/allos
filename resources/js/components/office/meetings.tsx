import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog, FormFields } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { SubNav } from '@/components/office/sub-nav';
import { ActionButton, Modal } from '@/components/office/ui';
import { api } from '@/lib/api';
import { formatDate, formatTime, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attendee, Meeting, Option, Room } from '@/types/office';

export type ActionPoint = {
    id: number;
    title: string;
    user_id: number;
    user: { id: number; name: string };
    due_on: string | null;
    done: boolean;
    task_id: number | null;
    meeting: { id: number; title: string } | null;
};

type Check = {
    busy: { id: number; name: string; why: 'away' | 'meeting' }[];
    rooms: number[];
    slots: { starts_at: string; ends_at: string }[];
};

export const MeetingsNav = () => (
    <SubNav
        name="Meetings"
        pages={[
            { path: '/office/meetings', label: 'Schedule', icon: 'CalendarCheck' },
            { path: '/office/meetings/rooms', label: 'Rooms', icon: 'Buildings' },
        ]}
    />
);

/** The next full hour, or a chosen moment, for one hour. */
export function hourFrom(day?: string, minutes?: number): { starts_at: string; ends_at: string } {
    const from = day ? new Date(`${day}T00:00`) : new Date();
    from.setHours(minutes === undefined ? from.getHours() + 1 : 0, minutes ?? 0, 0, 0);
    const to = new Date(from.getTime() + 3_600_000);

    return { starts_at: toLocalInput(from.toISOString()), ends_at: toLocalInput(to.toISOString()) };
}

export function NewMeeting({ rooms, users }: { rooms: Room[]; users: Option[] }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button type="button" className="btn-primary" onClick={() => setOpen(true)}>
                <Icon name="Plus" size={16} />
                {t('New meeting')}
            </button>
            <MeetingDialog open={open} onClose={() => setOpen(false)} rooms={rooms} users={users} />
        </>
    );
}

type DialogProps = { rooms: Room[]; users: Option[]; initial?: FormValues; meeting?: Meeting; later?: number };

export function MeetingDialog({ open, onClose, ...form }: DialogProps & { open: boolean; onClose: () => void }) {
    return (
        <Modal open={open} onClose={onClose} wide title={form.meeting ? t('Edit meeting') : t('New meeting')}>
            <MeetingForm {...form} onDone={onClose} />
        </Modal>
    );
}

function MeetingForm({ rooms, users, initial = {}, meeting, later = 0, onDone }: DialogProps & { onDone: () => void }) {
    const form = useForm<FormValues>({
        title: meeting?.title ?? '',
        starts_at: toLocalInput(meeting?.starts_at),
        ends_at: toLocalInput(meeting?.ends_at),
        room_id: meeting?.room_id ?? '',
        link: meeting?.link ?? '',
        agenda: meeting?.agenda ?? '',
        attendee_ids: meeting?.attendees.map((a) => a.id) ?? [],
        repeat: '',
        repeat_until: '',
        following: false,
        ...(meeting ? {} : hourFrom()),
        ...initial,
    });
    const { data } = form;
    const [starts, ends, room] = [String(data.starts_at), String(data.ends_at), String(data.room_id ?? '')];
    const people = data.attendee_ids as (string | number)[];
    const check = useCheck(starts, ends, room, people.join(','), meeting?.id);
    const chosen = rooms.find((r) => String(r.id) === room);
    const taken = !!chosen && !!check && !check.rooms.includes(chosen.id);
    const count = new Set([...people.map(Number), ...(meeting ? [meeting.organizer_id] : [])]).size + (meeting ? 0 : 1);

    const change = (name: string, value: FormValues[string]) => {
        // The meeting keeps its length when its start moves.
        if (name === 'starts_at' && value && starts && ends > starts) {
            const end = new Date(new Date(String(value)).getTime() + new Date(ends).getTime() - new Date(starts).getTime());
            form.setData({ ...data, starts_at: value, ends_at: toLocalInput(end.toISOString()) });
        } else {
            form.setData(name, value);
        }
    };
    const send = (e: FormEvent) => {
        e.preventDefault();
        form[meeting ? 'put' : 'post'](meeting ? `/office/meetings/${meeting.id}` : '/office/meetings', { preserveScroll: true, onSuccess: onDone });
    };
    const field = (fields: FieldDef[]) => <FormFields fields={fields} data={data} errors={form.errors as Partial<Record<string, string>>} onChange={change} />;

    return (
        <form onSubmit={send} className="grid gap-4">
            {field([
                { name: 'title', label: 'Title', required: true },
                { name: 'starts_at', label: 'Starts', type: 'datetime-local', required: true, half: true },
                { name: 'ends_at', label: 'Ends', type: 'datetime-local', required: true, half: true },
                { name: 'attendee_ids', label: 'People', type: 'people', options: users },
            ])}
            {check && (check.busy.length > 0 || taken) && (
                <div role="status" className="rounded-xl bg-amber-50 p-3.5 text-sm text-amber-900">
                    <ul className="grid gap-1">
                        {check.busy.map((b) => (
                            <li key={b.id} className="flex items-center gap-2">
                                <Icon name="Warning" /> {b.why === 'away' ? t(':name is on leave.', { name: b.name }) : t(':name is in another meeting.', { name: b.name })}
                            </li>
                        ))}
                        {taken && (
                            <li className="flex items-center gap-2">
                                <Icon name="Warning" /> {t(':name is booked at this time.', { name: chosen.name })}
                            </li>
                        )}
                    </ul>
                    {check.slots.length > 0 && (
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <span>{t('Free for everybody:')}</span>
                            {check.slots.map((s) => (
                                <button key={s.starts_at} type="button" className="btn-outline btn-xs" onClick={() => form.setData({ ...data, starts_at: toLocalInput(s.starts_at), ends_at: toLocalInput(s.ends_at) })}>
                                    {formatDate(s.starts_at)}, {formatTime(s.starts_at)}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            )}
            {check && check.busy.length === 0 && !taken && people.length > 0 && (
                <p role="status" className="flex items-center gap-2 text-sm text-emerald-700">
                    <Icon name="CheckCircle" /> {t('Everybody is free at this time.')}
                </p>
            )}
            {field([
                {
                    name: 'room_id',
                    label: 'Room',
                    type: 'select',
                    none: 'No room',
                    half: true,
                    options: rooms.map((r) => ({ id: r.id, name: [r.name, r.capacity && t(':n seats', { n: r.capacity }), check && !check.rooms.includes(r.id) && t('booked')].filter(Boolean).join(' · ') })),
                    hint: chosen?.capacity && count > chosen.capacity ? 'There are more people than seats.' : undefined,
                },
                { name: 'link', label: 'Online link', type: 'url', half: true, placeholder: 'https://' },
                { name: 'agenda', label: 'Agenda', type: 'textarea', rows: 3 },
                ...(meeting
                    ? []
                    : ([
                          {
                              name: 'repeat',
                              label: 'Repeats',
                              type: 'select',
                              none: 'Does not repeat',
                              half: true,
                              options: [
                                  { id: 'daily', name: t('Every working day') },
                                  { id: 'weekly', name: t('Every week') },
                                  { id: 'biweekly', name: t('Every two weeks') },
                                  { id: 'monthly', name: t('Every month') },
                              ],
                          },
                          ...(data.repeat ? [{ name: 'repeat_until', label: 'Until', type: 'date', required: true, half: true }] : []),
                      ] as FieldDef[])),
                ...(later > 0 ? ([{ name: 'following', label: t('Change the :n later meetings of this series too', { n: later }), type: 'checkbox' }] as FieldDef[]) : []),
            ])}
            <div className="modal-footer mt-0!">
                <button type="submit" className="btn-primary" disabled={form.processing}>
                    {form.processing ? t('Saving…') : meeting ? t('Save') : t('Schedule')}
                </button>
            </div>
        </form>
    );
}

function useCheck(starts: string, ends: string, room: string, people: string, except?: number): Check | null {
    const [result, setResult] = useState<{ key: string; check: Check } | null>(null);
    const query = new URLSearchParams({ starts_at: starts, ends_at: ends });

    if (room) {
        query.set('room_id', room);
    }

    if (except) {
        query.set('except', String(except));
    }

    people
        .split(',')
        .filter(Boolean)
        .forEach((p) => query.append('people[]', p));
    const key = starts && ends > starts ? query.toString() : '';

    useEffect(() => {
        if (!key) {
            return;
        }

        let current = true;
        const timer = setTimeout(
            () =>
                api<Check>(`/office/meetings/check?${key}`)
                    .then((check) => current && setResult({ key, check }))
                    // Saving still checks the room.
                    .catch(() => current && setResult(null)),
            300,
        );

        return () => {
            current = false;
            clearTimeout(timer);
        };
    }, [key]);

    // An answer about another time says nothing about this one.
    return result?.key === key ? result.check : null;
}

const answers = {
    yes: ['success', 'Coming'],
    maybe: ['warning', 'Maybe'],
    no: ['danger', 'Not coming'],
} as const;

export function Answer({ value }: { value: Attendee['pivot']['answer'] }) {
    const [tone, text] = value ? answers[value] : (['gray', 'No answer yet'] as const);

    return <span className={`badge badge-${tone}`}>{t(text)}</span>;
}

export function AnswerButtons({ meeting, answer, following = false }: { meeting: number; answer?: Attendee['pivot']['answer']; following?: boolean }) {
    const href = `/office/meetings/${meeting}/answer`;
    const note: FieldDef[] = [{ name: 'note', label: 'Reason or note' }];

    return (
        <span className="inline-flex flex-wrap gap-1.5">
            <ActionButton href={href} data={{ answer: 'yes', following }} icon="Check" variant={answer === 'yes' ? 'primary' : 'outline'}>
                {t('Coming')}
            </ActionButton>
            <FormDialog trigger={t('Maybe')} small variant={answer === 'maybe' ? 'primary' : 'outline'} title={t('Maybe')} subtitle={t('The organizer is told.')} fields={note} extra={{ answer: 'maybe', following }} action={href} submit="Send" />
            <FormDialog trigger={t('Not coming')} icon="X" small variant={answer === 'no' ? 'primary' : 'outline'} title={t('Not coming')} subtitle={t('The organizer is told.')} fields={note} extra={{ answer: 'no', following }} action={href} submit="Send" />
        </span>
    );
}

/** Lays things that overlap in time next to each other. */
export function lanes<T extends { from: number; to: number }>(items: T[]): (T & { lane: number; of: number })[] {
    const out: (T & { lane: number; of: number })[] = [];
    let group: (T & { lane: number; of: number })[] = [];
    let end = -1;

    for (const item of [...items].sort((a, b) => a.from - b.from || b.to - a.to)) {
        if (item.from >= end) {
            group = [];
            end = -1;
        }

        let lane = 0;

        while (group.some((g) => g.lane === lane && g.to > item.from)) {
            lane++;
        }

        const placed = { ...item, lane, of: 1 };
        group.push(placed);
        out.push(placed);
        end = Math.max(end, item.to);
        const of = Math.max(...group.map((g) => g.lane)) + 1;
        group.forEach((g) => (g.of = of));
    }

    return out;
}

/** The part of a meeting that lies on one day, in minutes since midnight. */
export function minutesOn(day: string, starts: string, ends: string): { from: number; to: number } | null {
    const midnight = new Date(`${day}T00:00`).getTime();
    const from = Math.max(0, (new Date(starts).getTime() - midnight) / 60000);
    const to = Math.min(1440, (new Date(ends).getTime() - midnight) / 60000);

    return to > 0 && from < 1440 ? { from, to } : null;
}

/** Office hours, and more when something lies outside of them. */
export function hourRange(items: { from: number; to: number }[]): number[] {
    const first = Math.min(8, ...items.map((i) => Math.floor(i.from / 60)));
    const last = Math.max(18, ...items.map((i) => Math.ceil(i.to / 60)));

    return Array.from({ length: last - first }, (_, i) => first + i);
}
