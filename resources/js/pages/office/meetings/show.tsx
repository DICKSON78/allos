import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FilesPanel } from '@/components/office/files-panel';
import { FormDialog } from '@/components/office/form';
import { Answer, AnswerButtons, MeetingDialog } from '@/components/office/meetings';
import type { ActionPoint } from '@/components/office/meetings';
import { ActionButton, Avatar, Empty, Modal, PageHeader, Panel, showErrors } from '@/components/office/ui';
import { formatDate, formatDateTime, formatTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, Meeting, Option, Room } from '@/types/office';

type Guest = { id: number; name: string; organization: string | null; phone: string | null; email: string | null; checked_in_at: string | null };
type Full = Meeting & { attachments: Attachment[]; guests: Guest[]; actions: ActionPoint[] };
type Props = { meeting: Full; later: number; projects: Option[]; canMail: boolean; rooms: Room[]; users: Option[] };

export default function MeetingPage({ meeting, later, projects, canMail, rooms, users }: Props) {
    const { user, can } = usePage().props.auth;
    const [editing, setEditing] = useState(false);
    const [now] = useState(() => Date.now());
    const url = `/office/meetings/${meeting.id}`;
    const owns = !meeting.interview && (meeting.organizer_id === user.id || can.includes('office.manage'));
    const [started, over] = [new Date(meeting.starts_at).getTime() <= now, new Date(meeting.ends_at).getTime() <= now];
    const me = meeting.attendees.find((a) => a.id === user.id);
    const form = useForm({ minutes: meeting.minutes ?? '' });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${url}/minutes`, { preserveScroll: true, onSuccess: () => form.setDefaults() });
    };

    return (
        <>
            <PageHeader title={meeting.title} subtitle={`${formatDateTime(meeting.starts_at)} – ${formatTime(meeting.ends_at)}${meeting.room ? ` · ${meeting.room.name}` : ''}`} icon="CalendarBlank" back="/office/meetings">
                {meeting.interview && <Link href={`/office/interviews/${meeting.interview.id}`} className="btn-primary btn-xs">{t('Open interview')}</Link>}
                <a href={`${url}/calendar-file`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} />{t('Add to my calendar')}</a>
                {owns && (
                    <>
                        <button type="button" className="btn-outline btn-xs" onClick={() => setEditing(true)}><Icon name="PencilSimple" size={14} />{t('Edit')}</button>
                        <Cancel url={url} later={later} />
                        <MeetingDialog open={editing} onClose={() => setEditing(false)} rooms={rooms} users={users} meeting={meeting} later={later} />
                    </>
                )}
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Agenda')} icon="ListChecks">
                        <p className="break-words whitespace-pre-line">{meeting.agenda || t('No agenda.')}</p>
                        {meeting.link && <a href={meeting.link} target="_blank" rel="noopener noreferrer" className="btn-primary mt-4"><Icon name="VideoCamera" size={16} />{t('Join online')}</a>}
                    </Panel>
                    <Panel
                        title={t('Minutes')}
                        icon="FileText"
                        actions={meeting.minutes && !form.isDirty && <ActionButton href={`${url}/minutes/send`} icon="PaperPlaneTilt">{meeting.minutes_sent_at ? t('Send again') : t('Send to everybody')}</ActionButton>}
                    >
                        <form onSubmit={save}>
                            <textarea className="form-textarea" rows={10} aria-label={t('Minutes')} placeholder={t('What was discussed and decided')} value={form.data.minutes} onChange={(e) => form.setData('minutes', e.target.value)} />
                            {form.errors.minutes && <p role="alert" className="text-(--o-danger)">{form.errors.minutes}</p>}
                            <div className="mt-3 flex flex-wrap items-center gap-3">
                                <button type="submit" disabled={form.processing || !form.isDirty} className="btn-primary">{t('Save minutes')}</button>
                                {meeting.minutes_sent_at && <span className="text-xs text-(--o-muted)">{t('Sent on :date', { date: formatDateTime(meeting.minutes_sent_at) })}</span>}
                            </div>
                        </form>
                    </Panel>
                    <Panel
                        title={t('Action points')}
                        icon="CheckCircle"
                        actions={
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                variant="outline"
                                title={t('New action point')}
                                fields={[
                                    { name: 'title', label: 'What has to be done?', required: true },
                                    { name: 'user_id', label: 'Who does it?', type: 'select', options: users, required: true, half: true },
                                    { name: 'due_on', label: 'Due', type: 'date', half: true },
                                    ...(projects.length ? [{ name: 'project_id', label: 'Make it a task of', type: 'select' as const, none: 'No project', options: projects }] : []),
                                ]}
                                initial={{ user_id: user.id }}
                                action={`${url}/actions`}
                            />
                        }
                    >
                        {meeting.actions.length === 0 && <Empty icon="ListChecks" message={t('Nothing was agreed yet.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {meeting.actions.map((a) => (
                                <li key={a.id} className="flex items-center gap-3 py-3">
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-(--o-primary)"
                                        aria-label={t('Done: :title', { title: a.title })}
                                        checked={a.done}
                                        disabled={!!a.task_id || !(a.user_id === user.id || owns)}
                                        onChange={() => router.post(`/office/meetings/actions/${a.id}/toggle`, {}, { preserveScroll: true, onError: showErrors })}
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className={cn('block', a.done && 'text-(--o-muted) line-through')}>{a.title}</span>
                                        <span className="text-xs text-(--o-muted)">
                                            {a.user.name}
                                            {a.due_on && <span className={cn(!a.done && a.due_on < isoDate() && 'font-medium text-(--o-danger)')}> · {t('due :date', { date: formatDate(a.due_on) })}</span>}
                                        </span>
                                    </span>
                                    {a.task_id && <Link href={`/office/tasks/${a.task_id}`} className="btn-outline btn-xs">{t('Open task')}</Link>}
                                    {owns && <ActionButton href={`/office/meetings/actions/${a.id}`} method="delete" icon="Trash" title={t('Remove')} confirm={a.task_id ? t('Remove this action point? Its task stays in the project.') : t('Remove this action point?')} />}
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    {me && me.id !== meeting.organizer_id && !over && (
                        <Panel title={t('Are you coming?')} icon="CalendarCheck">
                            <AnswerButtons meeting={meeting.id} answer={me.pivot.answer} />
                        </Panel>
                    )}
                    <Panel title={t('People')} icon="UsersThree">
                        {owns && started && <p className="mb-3 text-xs text-(--o-muted)">{t('Tick who was there.')}</p>}
                        <ul className="space-y-3">
                            {meeting.attendees.map((a) => (
                                <li key={a.id} className="flex items-center gap-3">
                                    {owns && started && (
                                        <input type="checkbox" className="size-4 accent-(--o-primary)" aria-label={t(':name was there', { name: a.name })} checked={!!a.pivot.attended} onChange={(e) => router.post(`${url}/attendance`, { user_id: a.id, attended: e.target.checked }, { preserveScroll: true, onError: showErrors })} />
                                    )}
                                    <Avatar name={a.name} />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate">{a.name}</span>
                                        {(a.id === meeting.organizer_id || a.pivot.note) && <span className="block text-xs text-(--o-muted)">{[a.id === meeting.organizer_id && t('Organizer'), a.pivot.note].filter(Boolean).join(' · ')}</span>}
                                    </span>
                                    {started && a.pivot.attended !== null ? <span className={`badge badge-${a.pivot.attended ? 'success' : 'gray'}`}>{a.pivot.attended ? t('Was there') : t('Was not there')}</span> : <Answer value={a.pivot.answer} />}
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    {(owns || meeting.guests.length > 0) && (
                        <Panel
                            title={t('Guests')}
                            icon="IdentificationCard"
                            actions={
                                owns && !over && (
                                    <FormDialog
                                        trigger={t('Add')}
                                        icon="Plus"
                                        small
                                        variant="outline"
                                        title={t('Add a guest')}
                                        subtitle={t('The reception expects them at the start of the meeting.')}
                                        fields={[
                                            { name: 'name', label: 'Name', required: true },
                                            { name: 'organization', label: 'Company', half: true },
                                            { name: 'phone', label: 'Phone', half: true },
                                            { name: 'email', label: 'Email', type: 'email', hint: canMail ? 'They get an invitation with the time and place.' : 'No invitation is sent, because email is not set up yet.' },
                                        ]}
                                        action={`${url}/guests`}
                                    />
                                )
                            }
                        >
                            {meeting.guests.length === 0 && <p className="text-(--o-muted)">{t('Nobody from outside.')}</p>}
                            <ul className="space-y-3">
                                {meeting.guests.map((g) => (
                                    <li key={g.id} className="flex items-center justify-between gap-3">
                                        <span className="min-w-0">
                                            <span className="block truncate">{g.name}</span>
                                            <span className="block truncate text-xs text-(--o-muted)">{[g.organization, g.phone, g.email].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        {g.checked_in_at ? <span className="badge badge-success">{t('Arrived')}</span> : owns && <ActionButton href={`${url}/guests/${g.id}`} method="delete" icon="Trash" title={t('Remove')} confirm={t('Remove :name?', { name: g.name })} />}
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                    <FilesPanel files={meeting.attachments} action={`${url}/files`} />
                </div>
            </div>
        </>
    );
}

function Cancel({ url, later }: { url: string; later: number }) {
    const [open, setOpen] = useState(false);
    const send = (following: boolean) => router.post(url, { _method: 'delete', following }, { onError: showErrors, onFinish: () => setOpen(false) });

    return (
        <>
            <button type="button" className="btn-outline btn-xs" onClick={() => setOpen(true)}><Icon name="Trash" size={14} />{t('Cancel meeting')}</button>
            <Modal open={open} onClose={() => setOpen(false)} title={t('Cancel this meeting?')} subtitle={t('Its minutes, files and action points are deleted, and the people are told.')}>
                <div className="modal-footer mt-0! flex-wrap">
                    <button type="button" className="btn-outline" onClick={() => setOpen(false)}>{t('Keep it')}</button>
                    <button type="button" className="btn-danger" onClick={() => send(false)}>{later > 0 ? t('Only this one') : t('Yes, cancel')}</button>
                    {later > 0 && <button type="button" className="btn-danger" onClick={() => send(true)}>{t('This and :n later', { n: later })}</button>}
                </div>
            </Modal>
        </>
    );
}
