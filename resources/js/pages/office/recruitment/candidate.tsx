import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts } from '@/components/office/finance';
import { DialogForm, FormDialog } from '@/components/office/form';
import { RecruitmentNav, RejectDialog, ScoreTable, candidateFields, interviewFields, interviewTime, linkClass, offerFields, stages } from '@/components/office/recruitment';
import type { Interview } from '@/components/office/recruitment';
import { ActionButton, Empty, FileLinks, Modal, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, toLocalInput } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, OfficeActivity, Option, Person } from '@/types/office';

type Template = { subject: string; body: string };
type Note = { id: number; body: string; user_id: number | null; user: Person | null; created_at: string };
type Props = {
    candidate: {
        id: number;
        vacancy_id: number;
        name: string;
        email: string;
        phone: string;
        message: string | null;
        status: string;
        source: string;
        referred_by: string | null;
        created_at: string;
        closed_at: string | null;
        closed_reason: string | null;
        closed_note: string | null;
        cv: Attachment | null;
        attachments: Attachment[];
        user: Person | null;
        rating: number | null;
        vacancy: { id: number; title: string; type: string; location: string; display_status: string; criteria: string[] };
    };
    interviews: Interview[];
    offers: { id: number; number: string; job_title: string; salary?: number; starts_on: string; display_status: string }[];
    canOffer: boolean;
    offerStart: Record<string, string | number | null> | null;
    notes: Note[];
    activities: OfficeActivity[];
    others: { id: number; name: string; status: string; created_at: string; vacancy: { title: string } }[];
    invitation: { email: string; expires_at: string } | null;
    emails: Record<string, Template>;
    canMail: boolean;
    kinds: string[];
    contracts: string[];
    roles: string[];
    users: Option[];
    rooms: Option[];
    departments: Option[];
    vacancies: Option[];
    sources: string[];
    reasons: string[];
};

export default function CandidatePage(p: Props) {
    const { candidate: c, interviews, offers } = p;
    const { user, can } = usePage().props.auth;
    const [rejecting, setRejecting] = useState(false);
    const url = `/office/candidates/${c.id}`;
    const open = stages.includes(c.status);
    const at = stages.indexOf(c.status);
    const seesPay = can.includes('payroll.view');
    const accepted = offers.some((o) => o.display_status === 'accepted');

    return (
        <>
            <PageHeader title={c.name} subtitle={c.vacancy.title} icon="User" back={`/office/vacancies/${c.vacancy_id}`} badge={<Status value={c.status} />}>
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    small
                    variant="outline"
                    title={t('Edit candidate')}
                    fields={candidateFields(p.sources, p.vacancies)}
                    initial={{ vacancy_id: c.vacancy_id, name: c.name, email: c.email, phone: c.phone, source: c.source, referred_by: c.referred_by, message: c.message }}
                    action={url}
                    method="put"
                />
                {!c.user && !accepted && <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this candidate with the CV, interviews and notes?')} />}
                {p.canMail && <EmailButton url={url} emails={p.emails} to={c.email} />}
                {open && (
                    <>
                        <FormDialog trigger={t('Withdrew')} icon="SignOut" small variant="outline" title={t('The candidate withdrew')} fields={[{ name: 'note', label: 'Why?', type: 'textarea', rows: 2 }]} action={`${url}/withdraw`} />
                        <button type="button" className="btn-outline btn-xs" onClick={() => setRejecting(true)}><Icon name="XCircle" size={14} /> {t('Reject')}</button>
                        <ActionButton href={`${url}/hire`} icon="Handshake" variant="primary" confirm={accepted ? t('Hire :name?', { name: c.name }) : t('Hire :name without a signed job offer?', { name: c.name })}>{t('Hire')}</ActionButton>
                    </>
                )}
            </PageHeader>
            <RecruitmentNav />
            {open && (
                <ol className="mb-5 flex flex-wrap gap-2" aria-label={t('Stage')}>
                    {stages.map((s, i) => (
                        <li key={s} className="min-w-32 flex-1">
                            <button
                                type="button"
                                aria-current={i === at ? 'step' : undefined}
                                onClick={() => i !== at && router.post(`${url}/move`, { status: s }, { preserveScroll: true, onError: showErrors })}
                                className={cn('w-full rounded-full border px-4 py-2 text-xs font-medium', i <= at ? 'border-(--o-primary) bg-(--o-primary) text-white' : 'border-(--o-border) bg-white hover:border-(--o-primary)')}
                            >
                                {label(s)}
                            </button>
                        </li>
                    ))}
                </ol>
            )}
            {(c.status === 'rejected' || c.status === 'withdrawn') && (
                <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-red-50 px-4 py-3 text-red-900">
                    <Icon name="XCircle" size={18} />
                    {[label(c.status), c.closed_reason && label(c.closed_reason), formatDate(c.closed_at), c.closed_note].filter(Boolean).join(' · ')}
                    <button type="button" className="ml-auto font-medium underline" onClick={() => router.post(`${url}/move`, { status: 'received' }, { preserveScroll: true, onError: showErrors })}>{t('Open again')}</button>
                </p>
            )}
            {c.status === 'hired' && <Hired {...p} canInvite={can.includes('users.manage')} canOpen={can.includes('people.manage')} />}
            {p.others.length > 0 && (
                <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    <Icon name="Info" size={18} />
                    {t('Applied before or for something else:')}
                    {p.others.map((o) => (
                        <Link key={o.id} href={`/office/candidates/${o.id}`} className="font-medium underline">{o.vacancy.title}, {formatDate(o.created_at)} ({label(o.status)})</Link>
                    ))}
                </p>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel
                        title={t('Interviews')}
                        icon="ChatsCircle"
                        actions={open && <FormDialog trigger={t('Plan interview')} icon="Plus" small title={t('Plan interview')} subtitle={t('The interviewers get an invitation, and the interview is in their calendar.')} fields={interviewFields(p)} action={`${url}/interviews`} />}
                    >
                        {interviews.length === 0 && <Empty icon="ChatsCircle" message={t('No interview yet.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {interviews.map((i) => <InterviewRow key={i.id} interview={i} open={open} {...p} />)}
                        </ul>
                    </Panel>
                    {(seesPay || offers.length > 0) && (
                        <Panel
                            title={t('Job offer')}
                            icon="FileText"
                            actions={p.canOffer && p.offerStart && <FormDialog trigger={t('Prepare offer')} icon="Plus" small wide title={t('Prepare a job offer')} subtitle={t('Somebody else approves it before the candidate sees it.')} fields={offerFields(p.contracts, p.departments)} initial={p.offerStart} action={`${url}/offers`} />}
                        >
                            {offers.length === 0 && <Empty icon="FileText" message={t('No offer yet.')} />}
                            <ul className="divide-y divide-(--o-border)">
                                {offers.map((o) => (
                                    <li key={o.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                                        <span>
                                            {seesPay ? <Link href={`/office/offers/${o.id}`} className={linkClass}>{o.number}</Link> : <strong className="font-medium">{o.number}</strong>}
                                            <span className="block text-xs text-(--o-muted)">{[o.job_title, o.salary !== undefined && formatMoney(o.salary, 'TZS'), t('from :date', { date: formatDate(o.starts_on) })].filter(Boolean).join(' · ')}</span>
                                        </span>
                                        <Status value={o.display_status} />
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                    <Notes notes={p.notes} url={url} me={user.id} />
                    <Panel title={t('History')} icon="Clock"><ActivityList items={p.activities} /></Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <Facts
                            rows={[
                                ['Email', <a key="e" href={`mailto:${c.email}`} className={`break-all ${linkClass}`}>{c.email}</a>],
                                ['Phone', <a key="p" href={`tel:${c.phone.replaceAll(' ', '')}`} className={linkClass}>{c.phone}</a>],
                                ['CV', c.cv && <FileLinks files={[c.cv]} />],
                                ['Vacancy', <Link key="v" href={`/office/vacancies/${c.vacancy_id}`} className={linkClass}>{c.vacancy.title}</Link>],
                                ['Source', [label(c.source), c.referred_by].filter(Boolean).join(', ')],
                                ['Applied', formatDate(c.created_at)],
                                ['Average points', c.rating?.toFixed(1)],
                            ]}
                        />
                        {c.message && (
                            <div className="mt-4 border-t border-(--o-border) pt-4">
                                <p className="text-xs text-(--o-muted)">{t('Message')}</p>
                                <p className="mt-1 break-words whitespace-pre-line">{c.message}</p>
                            </div>
                        )}
                    </Panel>
                    <FilesPanel files={c.attachments} action={`${url}/files`} />
                </div>
            </div>
            <RejectDialog target={rejecting ? { name: c.name, action: `${url}/reject` } : null} reasons={p.reasons} canMail={p.canMail} onClose={() => setRejecting(false)} />
        </>
    );
}

function InterviewRow({ interview: i, open, ...o }: Props & { interview: Interview; open: boolean }) {
    const url = `/office/interviews/${i.id}`;
    const settled = i.status !== 'planned' || i.scorecards.length + i.hidden > 0;

    return (
        <li className="py-4 first:pt-0 last:pb-0">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <Link href={url} className={linkClass}>{interviewTime(i)}</Link> <Status value={i.status} />
                    <p className="mt-1 text-xs text-(--o-muted)">{[label(i.kind), i.room?.name].filter(Boolean).join(' · ')}</p>
                    <p className="mt-1 flex flex-wrap gap-x-3 text-xs text-(--o-muted)">
                        {i.interviewers.map((x) => (
                            <span key={x.id} className="inline-flex items-center gap-1"><Icon name={x.done ? 'CheckCircle' : 'Hourglass'} /> {x.name}</span>
                        ))}
                    </p>
                </div>
                {open && (
                    <span className="inline-flex flex-wrap gap-1.5">
                        {i.started && i.status === 'planned' && !settled && <ActionButton href={`${url}/mark`} data={{ status: 'held' }} icon="Check" title={t('It took place')} />}
                        {i.started && i.status !== 'no_show' && i.scorecards.length + i.hidden === 0 && <ActionButton href={`${url}/mark`} data={{ status: 'no_show' }} icon="EyeSlash" title={t('The candidate did not come')} />}
                        <FormDialog
                            icon="PencilSimple"
                            small
                            variant="outline"
                            triggerTitle={t('Edit')}
                            title={t('Edit interview')}
                            fields={interviewFields(o)}
                            initial={{ kind: i.kind, starts_at: toLocalInput(i.starts_at), ends_at: toLocalInput(i.ends_at), room_id: i.room_id, link: i.link, agenda: i.agenda, attendee_ids: i.interviewers.map((x) => x.id) }}
                            action={url}
                            method="put"
                        />
                        {!settled && <ActionButton href={url} method="delete" icon="Trash" title={t('Cancel interview')} confirm={t('Cancel this interview? The interviewers are told. Tell the candidate yourself.')} />}
                    </span>
                )}
            </div>
            {i.scorecards.length > 0 && <div className="mt-3"><ScoreTable cards={i.scorecards} /></div>}
            {i.hidden > 0 && <p className="mt-3 text-xs text-(--o-muted)">{t('Give your own points to see those of the others.')} <Link href={url} className={linkClass}>{t('Give points')}</Link></p>}
        </li>
    );
}

function Notes({ notes, url, me }: { notes: Note[]; url: string; me: number }) {
    const form = useForm({ body: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${url}/notes`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <Panel title={t('Notes')} icon="ChatCircleText">
            <form onSubmit={submit}>
                <textarea className="form-textarea" rows={2} required maxLength={5000} aria-label={t('New note')} placeholder={t('Only seen by those who recruit')} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                {form.errors.body && <p role="alert" className="text-xs text-(--o-danger)">{form.errors.body}</p>}
                <button type="submit" className="btn-primary btn-xs mt-2" disabled={form.processing || !form.data.body.trim()}>{t('Add note')}</button>
            </form>
            <ul className="mt-4 space-y-4">
                {notes.map((n) => (
                    <li key={n.id} className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="break-words whitespace-pre-line">{n.body}</p>
                            <p className="mt-1 text-xs text-(--o-muted)">{[n.user?.name, formatDateTime(n.created_at)].filter(Boolean).join(' · ')}</p>
                        </div>
                        {n.user_id === me && (
                            <span className="inline-flex shrink-0 gap-1.5">
                                <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit note')} fields={[{ name: 'body', label: 'Note', type: 'textarea', required: true }]} initial={{ body: n.body }} action={`/office/candidates/notes/${n.id}`} method="put" />
                                <ActionButton href={`/office/candidates/notes/${n.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this note?')} />
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

function EmailButton({ url, emails, to }: { url: string; emails: Record<string, Template>; to: string }) {
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState('');
    const names: Record<string, string> = { '': 'Empty message', interview: 'Interview', more: 'Ask for papers', rejected: 'Not chosen' };

    return (
        <>
            <button type="button" className="btn-outline btn-xs" onClick={() => setOpen(true)}><Icon name="EnvelopeSimple" size={14} /> {t('Email')}</button>
            <Modal open={open} onClose={() => setOpen(false)} title={t('Email the candidate')} subtitle={to} wide>
                <label className="mb-4 block">
                    <span className="form-label block">{t('Start from')}</span>
                    <select className="form-select" value={kind} onChange={(e) => setKind(e.target.value)}>
                        {Object.entries(names).map(([k, n]) => <option key={k} value={k}>{t(n)}</option>)}
                    </select>
                </label>
                <DialogForm
                    key={kind}
                    fields={[
                        { name: 'subject', label: 'Subject', required: true },
                        { name: 'body', label: 'Message', type: 'textarea', rows: 10, required: true },
                    ]}
                    initial={emails[kind]}
                    action={`${url}/email`}
                    submit="Send"
                    onDone={() => setOpen(false)}
                />
            </Modal>
        </>
    );
}

/** After hiring: the link for the account, once, and then the way to the employee file. */
function Hired({ candidate: c, invitation, offers, offerStart, roles, departments, canInvite, canOpen }: Props & { canInvite: boolean; canOpen: boolean }) {
    const [link, setLink] = useState<{ url: string; email: string; sent: boolean } | null>(null);
    const from = offers.find((o) => o.display_status === 'accepted');

    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash;

                if (flash?.invitation) {
                    setLink(flash.invitation);
                }
            }),
        [],
    );

    let text: ReactNode = canInvite ? t('Hired. Create the invitation so the new colleague can open an account.') : t('Hired. An administrator creates the account.');

    if (c.user) {
        text = <>{t('Hired, and works here now.')} {canOpen && <Link href={`/office/people/${c.user.id}`} className="font-medium underline">{t('Open the employee file')}</Link>}</>;
    } else if (invitation) {
        text = t('Hired. The invitation for :email is valid until :date.', { email: invitation.email, date: formatDate(invitation.expires_at) });
    }

    return (
        <div className="mb-5 rounded-2xl bg-(--o-tint) px-4 py-3">
            <div className="flex flex-wrap items-center gap-2.5">
                <Icon name="Handshake" size={18} />
                <span className="min-w-0 flex-1">{text}</span>
                {canInvite && !c.user && (
                    <FormDialog
                        trigger={invitation ? t('New invitation') : t('Create invitation')}
                        icon="UserPlus"
                        small
                        title={t('Create invitation')}
                        subtitle={t('When the account is opened, the contract dates, salary and signed offer go into the employee file.')}
                        fields={[
                            { name: 'email', label: 'Email for the account', type: 'email', required: true, hint: 'The work email, if there is one already.' },
                            { name: 'role', label: 'Role', type: 'select', options: roles.map((r) => ({ id: r, name: t(r) })), half: true },
                            { name: 'department_id', label: 'Department', type: 'select', options: departments, none: 'No department', half: true },
                            { name: 'job_title', label: 'Job title' },
                        ]}
                        initial={{ email: c.email, role: 'Staff', job_title: from?.job_title ?? c.vacancy.title, department_id: offerStart?.department_id ?? null }}
                        action={`/office/candidates/${c.id}/invite`}
                        submit="Create invitation"
                    />
                )}
            </div>
            {link && (
                <div className="mt-3">
                    <p className="mb-2 text-xs">{link.sent ? t('We sent this link to :email. You can also share it yourself.', { email: link.email }) : t('Email is not working yet, so send this link to :email yourself, for example by WhatsApp. It is shown only once.', { email: link.email })}</p>
                    <div className="flex gap-2">
                        <input readOnly className="form-input" aria-label={t('Invitation link')} value={link.url} onFocus={(e) => e.target.select()} />
                        <button type="button" className="btn-primary shrink-0" onClick={() => void navigator.clipboard.writeText(link.url).then(() => toast.success(t('Link copied.')))}><Icon name="Copy" size={16} /> {t('Copy')}</button>
                    </div>
                </div>
            )}
        </div>
    );
}
