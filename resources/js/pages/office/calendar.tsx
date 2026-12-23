import { router } from '@inertiajs/react';
import { NewMeeting } from '@/components/office/meetings';
import { MonthGrid, MonthNav } from '@/components/office/month';
import { PageHeader } from '@/components/office/ui';
import { formatTime, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Meeting, Option, Room } from '@/types/office';

type Props = {
    month: string;
    meetings: Meeting[];
    leave: { id: number; user: string; starts_on: string; ends_on: string }[];
    tasks: { id: number; title: string; due_on: string }[];
    rooms: Room[];
    users: Option[];
};

export default function Calendar({
    month,
    meetings,
    leave,
    tasks,
    rooms,
    users,
}: Props) {
    return (
        <>
            <PageHeader
                title={t('Calendar')}
                subtitle={t('Your meetings and deadlines, and who is on leave')}
                icon="CalendarBlank"
            >
                <NewMeeting rooms={rooms} users={users} />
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
        </>
    );
}
