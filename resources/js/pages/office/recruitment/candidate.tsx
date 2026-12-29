import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { Accounts } from '@/components/office/accounts';
import { ProfileView } from '@/components/office/applicant-profile';
import type { ApplicantProfile } from '@/components/office/applicant-profile';
import { CandidateMessages } from '@/components/office/candidate-messages';
import type { CandidateMessage } from '@/components/office/candidate-messages';
import { ActivityList } from '@/components/office/activity-list';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts } from '@/components/office/finance';
import { DialogForm, FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { RecruitmentNav, RejectDialog, ScoreTable, assessmentFields, candidateFields, interviewAnswers, interviewFields, interviewTime, linkClass, named, offerFields, stages } from '@/components/office/recruitment';
import { AssessmentResult } from '@/components/office/assessment-result';
import type { Assessment, Interview } from '@/components/office/recruitment';
import { ActionButton, Empty, FileLinks, Modal, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, isoDate, toLocalInput } from '@/lib/format';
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
        applicant_id: number | null;
        answers: { question: string; kind: string; answer: string }[] | null;
        profile: ApplicantProfile | null;
        rating: number | null;
        interviewed: boolean;
        vacancy: { id: number; title: string; type: string; location: string; display_status: string; criteria: string[] };
    };
    interviews: Interview[];
    offers: { id: number; number: string; job_title: string; salary?: number; starts_on: string; display_status: string }[];
    canOffer: boolean;
    offerStart: Record<string, string | number | null> | null;
    messages: CandidateMessage[];
    notes: Note[];
    activities: OfficeActivity[];
    others: { id: number; name: string; status: string; created_at: string; vacancy: { title: string } }[];
    assessment: Assessment | null;
    passMark: number;
    departmentId: number | null;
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
    const employs = can.includes('people.manage') || can.includes('users.manage');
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
                        {p.assessment?.result === 'passed' && employs && <CreateEmployee {...p} />}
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
            <Accounts />
            {c.status === 'hired' && (
                <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-(--o-tint) px-4 py-3">
                    <Icon name="Handshake" size={18} />
                    {t('Hired, and works here now.')}
                    {c.user && can.includes('people.manage') && <Link href={`/office/people/${c.user.id}`} className="font-medium underline">{t('Open the employee file')}</Link>}
                </p>
            )}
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
                    {c.applicant_id !== null && <CandidateMessages messages={p.messages} name={c.name} url={url} />}
                    {!!c.answers?.length && (
                        <Panel title={t('Answers')} icon="Question">
                            <dl className="space-y-4">
                                {c.answers.map((a) => <div key={a.question}><dt className="text-xs text-(--o-muted)">{a.question}</dt><dd className="mt-0.5 break-words whitespace-pre-line">{a.kind === 'yes_no' ? label(a.answer) : a.answer}</dd></div>)}
                            </dl>
                        </Panel>
                    )}
                    {c.profile && <Panel title={t('Profile on the day of the application')} icon="IdentificationCard"><ProfileView profile={c.profile} /></Panel>}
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
                    <AssessmentPanel {...p} open={open} url={url} />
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
                                ...(c.applicant_id ? [['Account', <Link key="a" href={`/office/applicants/${c.applicant_id}`} className={linkClass}>{t('Applicant portal')}</Link>] as [string, ReactNode]] : []),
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
                    {i.candidate_answer && <p className={cn('mt-1 flex items-start gap-1.5 text-xs', i.candidate_answer === 'yes' ? 'text-(--o-muted)' : 'font-medium text-amber-800')}><Icon name={i.candidate_answer === 'yes' ? 'CheckCircle' : 'Warning'} className="mt-0.5 shrink-0" /> {[t(interviewAnswers[i.candidate_answer]), i.candidate_note].filter(Boolean).join(': ')}</p>}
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

/** The department answers after the interviews. Its pass opens the way to the job. */
function AssessmentPanel({ candidate: c, assessment: a, departments, users, departmentId, passMark, open, url }: Props & { open: boolean; url: string }) {
    const form = (edit: boolean) => (
        <FormDialog
            trigger={edit ? t('Edit') : t('Send to a department')}
            icon={edit ? 'PencilSimple' : 'PaperPlaneTilt'}
            small
            variant={edit ? 'outline' : 'primary'}
            title={t('Assessment by a department')}
            subtitle={t('The department puts its result into the system. Only a candidate who passes can be hired.')}
            fields={assessmentFields(departments, users)}
            initial={a ? { department_id: a.department_id, assessor_id: a.assessor_id, pass_mark: a.pass_mark, due_on: a.due_on, instructions: a.instructions } : { department_id: departmentId, pass_mark: passMark }}
            action={`${url}/assessment`}
            submit={edit ? 'Save' : 'Send'}
        />
    );

    return (
        <Panel
            title={t('Department assessment')}
            icon="ClipboardText"
            actions={open && !a?.submitted_at && (
                <span className="inline-flex gap-1.5">
                    {form(!!a)}
                    {a && <ActionButton href={`${url}/assessment`} method="delete" icon="Trash" title={t('Withdraw')} confirm={t('Withdraw this assessment?')} />}
                </span>
            )}
        >
            {!a && <Empty icon="ClipboardText" message={c.interviewed ? t('Interviewed. Now a department has to assess the candidate.') : t('After the interview, send the candidate to a department.')} />}
            {a && !a.submitted_at && <p>{t('Waiting for :person, :department.', { person: a.person?.name ?? '–', department: a.department ?? '–' })} {a.due_on && t('Due :date.', { date: formatDate(a.due_on) })}</p>}
            {a?.submitted_at && <AssessmentResult assessment={a} />}
            {a?.mine && open && <p className="mt-3"><Link href={`/office/assessments/${a.id}`} className={linkClass}>{a.submitted_at ? t('Change the result') : t('Enter the result')}</Link></p>}
        </Panel>
    );
}

/** From candidate to employee in one step, without a link or an invitation. */
function CreateEmployee({ candidate: c, assessment, offers, offerStart, contracts, roles, departments, departmentId }: Props) {
    const { can } = usePage().props.auth;
    const offer = offers.find((o) => o.display_status === 'accepted');
    const pays = !offer && can.includes('payroll.manage');
    const fields: FieldDef[] = [
        { name: 'name', label: 'Full name', required: true },
        { name: 'email', label: 'Work email, to sign in', type: 'email', required: true, half: true },
        { name: 'phone', label: 'Phone', half: true },
        { name: 'job_title', label: 'Job title', required: true, half: true },
        { name: 'department_id', label: 'Department', type: 'select', options: departments, none: 'No department', half: true },
        ...(offer ? [] : [{ name: 'started_on', label: 'First day', type: 'date', required: true, half: true } as FieldDef]),
        ...(can.includes('users.manage') ? [{ name: 'role', label: 'Role', type: 'select', options: roles.map((r) => ({ id: r, name: t(r) })), half: true } as FieldDef] : []),
        ...(pays
            ? ([
                  { name: 'contract_type', label: 'Contract', type: 'select', options: named(contracts), half: true },
                  { name: 'contract_ends_on', label: 'Last day', type: 'date', half: true, hint: 'Only for fixed-term contracts and internships.' },
                  { name: 'salary', label: 'Basic salary a month (TZS)', half: true, hint: 'Somebody else approves it before payroll uses it.' },
              ] as FieldDef[])
            : []),
    ];

    return (
        <FormDialog
            trigger={t('Create employee')}
            icon="UserPlus"
            small
            wide
            title={t('Create the employee')}
            subtitle={offer ? t('The first day, contract and salary come from the signed offer :number.', { number: offer.number }) : t('The account opens at once. You get a first password to hand over.')}
            fields={fields}
            initial={{ name: c.name, email: c.email, phone: c.phone, job_title: offer?.job_title ?? c.vacancy.title, department_id: offerStart?.department_id ?? departmentId ?? assessment?.department_id ?? null, role: 'Staff', started_on: isoDate() }}
            action={`/office/candidates/${c.id}/employee`}
            submit="Create employee"
        />
    );
}
