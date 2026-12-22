import { router, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { meetingFields } from '@/components/office/meeting-fields';
import { MonthGrid, MonthNav } from '@/components/office/month';
import { ActionButton, PageHeader, Panel } from '@/components/office/ui';
import { formatTime, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Meeting, Option } from '@/types/office';

type Room = Option & {
    id: number;
    capacity: number | null;
    location: string | null;
};

type Props = {
    month: string;
    meetings: Meeting[];
    leave: { id: number; user: string; starts_on: string; ends_on: string }[];
    tasks: { id: number; title: string; due_on: string }[];
    rooms: Room[];
    users: Option[];
};

const roomFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'capacity', label: 'Seats', type: 'number', min: '1', half: true },
    { name: 'location', label: 'Location', half: true },
];

export default function Calendar({
    month,
    meetings,
    leave,
    tasks,
    rooms,
    users,
}: Props) {
    const manage = usePage().props.auth.can.includes('office.manage');

    return (
        <>
            <PageHeader
                title={t('Calendar')}
                subtitle={t('Your meetings and deadlines, and who is on leave')}
                icon="CalendarBlank"
            >
                <FormDialog
                    trigger={t('New meeting')}
                    icon="Plus"
                    title={t('New meeting')}
                    fields={meetingFields(rooms, users)}
                    action="/office/meetings"
                    submit="Schedule"
                />
            </PageHeader>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <MonthNav
                    month={month}
                    onChange={(m) => router.get('/office/calendar', { month: m })}
                />
                <div className="flex gap-2 text-xs">
                    <span className="rounded-md bg-(--o-primary-light) px-2 py-1 text-(--o-primary-dark)">
                        {t('Meeting')}
                    </span>
                    <span className="rounded-md bg-amber-100 px-2 py-1 text-amber-800">
                        {t('Leave')}
                    </span>
                    <span className="rounded-md bg-white px-2 py-1">
                        {t('Task due')}
                    </span>
                </div>
            </div>
            <MonthGrid
                month={month}
                entries={[
                    ...meetings.map((m) => ({
                        key: `m${m.id}`,
                        from: toLocalInput(m.starts_at).slice(0, 10),
                        to: toLocalInput(m.ends_at).slice(0, 10),
                        text: `${formatTime(m.starts_at)} ${m.title}`,
                        href: `/office/meetings/${m.id}`,
                        tone: 'meeting' as const,
                    })),
                    ...leave.map((l) => ({
                        key: `l${l.id}`,
                        from: l.starts_on,
                        to: l.ends_on,
                        text: l.user,
                        tone: 'leave' as const,
                    })),
                    ...tasks.map((x) => ({
                        key: `t${x.id}`,
                        from: x.due_on,
                        to: x.due_on,
                        text: x.title,
                        href: `/office/tasks/${x.id}`,
                        tone: 'task' as const,
                    })),
                ]}
            />
            <Panel
                title={t('Rooms')}
                icon="Buildings"
                className="mt-5"
                actions={
                    manage && (
                        <FormDialog
                            trigger={t('Add room')}
                            icon="Plus"
                            small
                            variant="outline"
                            title={t('Add room')}
                            fields={roomFields}
                            action="/office/rooms"
                        />
                    )
                }
            >
                <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {rooms.map((r) => (
                        <li
                            key={r.id}
                            className="flex items-center justify-between rounded-xl border border-(--o-border) p-3.5"
                        >
                            <span>
                                <span className="font-medium">{r.name}</span>
                                <span className="flex items-center gap-2 text-xs text-(--o-muted)">
                                    {r.capacity && (
                                        <span className="inline-flex items-center gap-1">
                                            <Icon name="Users" /> {r.capacity}
                                        </span>
                                    )}
                                    {r.location}
                                </span>
                            </span>
                            {manage && (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit room')}
                                        fields={roomFields}
                                        initial={{
                                            name: r.name,
                                            capacity: r.capacity,
                                            location: r.location,
                                        }}
                                        action={`/office/rooms/${r.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/rooms/${r.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Delete')}
                                        confirm={t(
                                            'Delete this room? Its meetings stay, without a room.',
                                        )}
                                    />
                                </span>
                            )}
                        </li>
                    ))}
                    {rooms.length === 0 && (
                        <li className="text-(--o-muted)">
                            {t('No rooms yet.')}
                        </li>
                    )}
                </ul>
            </Panel>
        </>
    );
}
