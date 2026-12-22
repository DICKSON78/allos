import { Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormDialog } from '@/components/office/form';
import { meetingFields } from '@/components/office/meeting-fields';
import {
    ActionButton,
    Avatar,
    PageHeader,
    Panel,
} from '@/components/office/ui';
import { formatDateTime, formatTime, toLocalInput } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Meeting, Option } from '@/types/office';

export default function MeetingPage({
    meeting,
    rooms,
    users,
}: {
    meeting: Meeting;
    rooms: Option[];
    users: Option[];
}) {
    const { user, can } = usePage().props.auth;
    const url = `/office/meetings/${meeting.id}`;
    const owns =
        !meeting.interview &&
        (meeting.organizer_id === user.id || can.includes('office.manage'));
    const form = useForm({ minutes: meeting.minutes ?? '' });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${url}/minutes`, { preserveScroll: true });
    };

    return (
        <>
            <PageHeader
                title={meeting.title}
                subtitle={`${formatDateTime(meeting.starts_at)} – ${formatTime(meeting.ends_at)}${meeting.room ? ` · ${meeting.room.name}` : ''}`}
                icon="CalendarBlank"
                back="/office/calendar"
            >
                {meeting.interview && (
                    <Link
                        href={`/office/interviews/${meeting.interview.id}`}
                        className="btn-primary btn-xs"
                    >
                        {t('Open interview')}
                    </Link>
                )}
                {owns && (
                    <>
                        <FormDialog
                            trigger={t('Edit')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            title={t('Edit meeting')}
                            fields={meetingFields(rooms, users)}
                            initial={{
                                title: meeting.title,
                                starts_at: toLocalInput(meeting.starts_at),
                                ends_at: toLocalInput(meeting.ends_at),
                                room_id: meeting.room_id,
                                link: meeting.link,
                                agenda: meeting.agenda,
                                attendee_ids: meeting.attendees.map(
                                    (a) => a.id,
                                ),
                            }}
                            action={url}
                            method="put"
                        />
                        <ActionButton
                            href={url}
                            method="delete"
                            icon="Trash"
                            confirm={t(
                                'Cancel this meeting? Its minutes are deleted and the people are told.',
                            )}
                        >
                            {t('Cancel meeting')}
                        </ActionButton>
                    </>
                )}
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_320px]">
                <div className="grid gap-5">
                    <Panel title={t('Agenda')} icon="ListChecks">
                        <p className="whitespace-pre-line">
                            {meeting.agenda || t('No agenda.')}
                        </p>
                        {meeting.link && (
                            <a
                                href={meeting.link}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="btn-primary mt-4"
                            >
                                {t('Join online')}
                            </a>
                        )}
                    </Panel>
                    <Panel title={t('Minutes')} icon="FileText">
                        <form onSubmit={save}>
                            <textarea
                                className="form-textarea"
                                rows={12}
                                aria-label={t('Minutes')}
                                placeholder={t(
                                    'What was discussed and decided',
                                )}
                                value={form.data.minutes}
                                onChange={(e) =>
                                    form.setData('minutes', e.target.value)
                                }
                            />
                            {form.errors.minutes && (
                                <p role="alert" className="text-(--o-danger)">
                                    {form.errors.minutes}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={form.processing || !form.isDirty}
                                className="btn-primary mt-3"
                            >
                                {t('Save minutes')}
                            </button>
                        </form>
                    </Panel>
                </div>
                <Panel title={t('People')} icon="UsersThree">
                    <ul className="space-y-3">
                        {meeting.attendees.map((a) => (
                            <li key={a.id} className="flex items-center gap-3">
                                <Avatar name={a.name} />
                                <span>
                                    {a.name}
                                    {a.id === meeting.organizer_id && (
                                        <span className="block text-xs text-(--o-muted)">
                                            {t('Organizer')}
                                        </span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </>
    );
}
