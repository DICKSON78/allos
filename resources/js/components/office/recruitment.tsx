import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DialogForm } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { SubNav } from '@/components/office/sub-nav';
import type { Question } from '@/components/office/question-editor';
import { Modal, Status } from '@/components/office/ui';
import { formatDateTime, formatTime, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Attachment, Option, Person } from '@/types/office';

export const RecruitmentNav = () => (
    <SubNav
        name="Recruitment"
        pages={[
            { path: '/office/vacancies', label: 'Vacancies', icon: 'Briefcase', can: 'careers.manage', also: ['/office/vacancies/'] },
            { path: '/office/candidates', label: 'Candidates', icon: 'Users', can: 'careers.manage', also: ['/office/candidates/'] },
            { path: '/office/applicants', label: 'Applicants', icon: 'IdentificationCard', can: 'careers.manage', also: ['/office/applicants/'] },
            { path: '/office/interviews', label: 'Interviews', icon: 'ChatsCircle', also: ['/office/interviews/'] },
            { path: '/office/assessments', label: 'Assessments', icon: 'ClipboardText', also: ['/office/assessments/'] },
            { path: '/office/offers', label: 'Offers', icon: 'FileText', can: 'payroll.view', also: ['/office/offers/'] },
            { path: '/office/recruitment-report', label: 'Report', icon: 'ChartLineUp', can: 'careers.manage' },
        ]}
    />
);

/** What the candidate said about the date in the applicant portal. */
export const interviewAnswers: Record<string, string> = { yes: 'The candidate will come', no: 'The candidate cannot come', other_time: 'The candidate asks for another time' };

export const stages = ['received', 'shortlisted', 'interview', 'offer'];
export const linkClass = 'font-medium text-(--o-primary-dark) hover:underline';
export const named = (list: string[]): Option[] => list.map((x) => ({ id: x, name: label(x) }));

export type Vacancy = {
    id: number;
    title: string;
    slug: string;
    department: string | null;
    location: string;
    type: string;
    summary: string | null;
    body: string;
    closes_on: string | null;
    closed_at: string | null;
    published: boolean;
    openings: number;
    owner_id: number | null;
    owner: Person | null;
    criteria: string[];
    questions: Question[];
    display_status: string;
    applications_count: number;
    hired_count: number;
    open_count?: number;
    new_count?: number;
};

export type VacancyChoices = { types: string[]; kinds: string[]; defaults: string[]; reasons: string[]; sources: string[]; recruiters: Option[] };

export const vacancyFields = (c: VacancyChoices): FieldDef[] => [
    { name: 'title', label: 'Job title', required: true },
    { name: 'location', label: 'Location', required: true, half: true },
    { name: 'department', label: 'Department', half: true },
    { name: 'type', label: 'Type', type: 'select', half: true, options: named(c.types) },
    { name: 'openings', label: 'Number of places', type: 'number', min: '1', max: '500', required: true, half: true },
    { name: 'closes_on', label: 'Closing date', type: 'date', half: true, hint: 'The advert leaves the website after this day.' },
    { name: 'owner_id', label: 'Responsible', type: 'select', half: true, options: c.recruiters, none: 'Everybody who recruits', hint: 'Hears about new applications.' },
    { name: 'summary', label: 'Summary', type: 'textarea', rows: 2 },
    { name: 'body', label: 'Duties and requirements', type: 'textarea', rows: 10, required: true },
    { name: 'criteria', label: 'What interviewers give points for', type: 'textarea', rows: 5, hint: 'One on each line. Applicants do not see this.' },
    { name: 'published', label: 'Show on the website', type: 'checkbox' },
];

export const vacancyValues = (v: Vacancy) => ({
    title: v.title,
    location: v.location,
    department: v.department,
    type: v.type,
    openings: v.openings,
    closes_on: v.closes_on,
    owner_id: v.owner_id,
    summary: v.summary,
    body: v.body,
    criteria: v.criteria.join('\n'),
    published: v.published,
});

export const candidateFields = (sources: string[], vacancies?: Option[]): FieldDef[] => [
    ...(vacancies ? ([{ name: 'vacancy_id', label: 'Vacancy', type: 'select', options: vacancies, required: true }] as FieldDef[]) : []),
    { name: 'name', label: 'Name', required: true },
    { name: 'email', label: 'Email', type: 'email', required: true, half: true },
    { name: 'phone', label: 'Phone', required: true, half: true },
    { name: 'source', label: 'How the person heard about it', type: 'select', options: named(sources), half: true },
    { name: 'referred_by', label: 'Referred by', half: true },
    { name: 'message', label: 'Message', type: 'textarea', rows: 3 },
    { name: 'cv', label: 'CV', type: 'file', hint: 'PDF or Word, up to 20 MB.' },
];

export function RejectDialog({ target, reasons, canMail, onClose }: { target: { name: string; action: string } | null; reasons: string[]; canMail: boolean; onClose: () => void }) {
    return (
        <Modal open={!!target} onClose={onClose} title={t('Reject')} subtitle={target?.name}>
            {target && (
                <DialogForm
                    fields={[
                        { name: 'reason', label: 'Reason', type: 'select', options: named(reasons), required: true, hint: 'Only for the office and the report.' },
                        { name: 'note', label: 'Details', type: 'textarea', rows: 2 },
                        ...(canMail ? ([{ name: 'email', label: 'Send the usual polite email', type: 'checkbox' }] as FieldDef[]) : []),
                    ]}
                    action={target.action}
                    submit="Reject"
                    onDone={onClose}
                />
            )}
        </Modal>
    );
}

export type Scorecard = { id: number; user: Person; scores: Record<string, number>; recommendation: string; comment: string | null; average: number };

export type Interview = {
    id: number;
    kind: string;
    status: string;
    candidate_answer: string | null;
    candidate_note: string | null;
    starts_at: string;
    ends_at: string;
    room_id: number | null;
    room: Person | null;
    link: string | null;
    agenda: string | null;
    meeting_id: number;
    interviewers: (Person & { done: boolean })[];
    mine: boolean;
    started: boolean;
    /** Scorecards of others, kept back until this person has given theirs. */
    hidden: number;
    scorecards: Scorecard[];
};

export const interviewFields = (o: { kinds: string[]; rooms: Option[]; users: Option[]; canMail: boolean }): FieldDef[] => [
    { name: 'kind', label: 'Kind', type: 'select', options: named(o.kinds) },
    { name: 'starts_at', label: 'Starts', type: 'datetime-local', required: true, half: true },
    { name: 'ends_at', label: 'Ends', type: 'datetime-local', required: true, half: true },
    { name: 'room_id', label: 'Room', type: 'select', options: o.rooms, none: 'No room', half: true },
    { name: 'link', label: 'Online link', type: 'url', half: true, placeholder: 'https://' },
    { name: 'attendee_ids', label: 'Interviewers', type: 'people', options: o.users, required: true },
    { name: 'agenda', label: 'Notes for the interviewers', type: 'textarea', rows: 3 },
    ...(o.canMail ? ([{ name: 'email', label: 'Email the date and place to the candidate', type: 'checkbox' }] as FieldDef[]) : []),
];

export const interviewTime = (i: Interview) => `${formatDateTime(i.starts_at)} – ${formatTime(i.ends_at)}`;

/** Points of every interviewer, one column each. */
export function ScoreTable({ cards }: { cards: Scorecard[] }) {
    const names = [...new Set(cards.flatMap((c) => Object.keys(c.scores)))];

    return (
        <>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-left text-(--o-muted)">
                            <th className="py-1.5 pr-3 font-medium">{t('Points, 1 to 5')}</th>
                            {cards.map((c) => (
                                <th key={c.id} className="px-2 py-1.5 text-right font-medium">{c.user.name}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {names.map((n) => (
                            <tr key={n} className="border-t border-(--o-border)">
                                <th className="py-1.5 pr-3 text-left font-normal">{n}</th>
                                {cards.map((c) => (
                                    <td key={c.id} className="px-2 py-1.5 text-right tabular-nums">{c.scores[n] ?? '–'}</td>
                                ))}
                            </tr>
                        ))}
                        <tr className="border-t border-(--o-border) font-semibold">
                            <th className="py-1.5 pr-3 text-left font-semibold">{t('Average')}</th>
                            {cards.map((c) => (
                                <td key={c.id} className="px-2 py-1.5 text-right tabular-nums">{c.average.toFixed(1)}</td>
                            ))}
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul className="mt-3 space-y-2">
                {cards.map((c) => (
                    <li key={c.id} className="text-sm break-words">
                        <strong className="font-medium">{c.user.name}</strong> <Status value={c.recommendation} />
                        {c.comment && <p className="mt-1 whitespace-pre-line text-(--o-muted)">{c.comment}</p>}
                    </li>
                ))}
            </ul>
        </>
    );
}

export type Applicant = { id: number; name: string; email: string; phone: string; status: string; vacancy: { id: number; title: string }; cv: Attachment | null; source: string; created_at: string };

export const offerFields = (contracts: string[], departments: Option[]): FieldDef[] => [
    { name: 'job_title', label: 'Job title', required: true, half: true },
    { name: 'department_id', label: 'Department', type: 'select', options: departments, none: 'No department', half: true },
    { name: 'contract_type', label: 'Contract', type: 'select', options: named(contracts), half: true },
    { name: 'salary', label: 'Basic salary a month (TZS)', required: true, half: true, hint: 'Before tax and other deductions.' },
    { name: 'starts_on', label: 'First day', type: 'date', required: true, half: true },
    { name: 'ends_on', label: 'Last day', type: 'date', half: true, hint: 'Only for fixed-term contracts and internships.' },
    { name: 'probation_months', label: 'Probation (months)', type: 'number', min: '0', max: '12', half: true },
    { name: 'place', label: 'Place of work', half: true },
    { name: 'valid_until', label: 'Answer by', type: 'date', min: isoDate(), required: true, half: true },
    { name: 'benefits', label: 'Benefits', type: 'textarea', rows: 3, placeholder: 'Health insurance, transport…' },
    { name: 'terms', label: 'Terms', type: 'textarea', rows: 5 },
];

export function CandidateLink({ id, children }: { id: number; children: ReactNode }) {
    return (
        <Link href={`/office/candidates/${id}`} className={linkClass}>
            {children}
        </Link>
    );
}

export type Assessment = {
    id: number;
    department_id: number | null;
    department: string | null;
    assessor_id: number | null;
    /** Who answers: the chosen person, or the head of the department. */
    person: Person | null;
    due_on: string | null;
    instructions: string | null;
    pass_mark: number;
    score: number | null;
    result: 'passed' | 'failed' | null;
    comment: string | null;
    submitted_at: string | null;
    submitted_by: string | null;
    files: Attachment[];
    mine: boolean;
};

export const assessmentFields = (departments: Option[], users: Option[]): FieldDef[] => [
    { name: 'department_id', label: 'Department', type: 'select', options: departments, half: true },
    { name: 'assessor_id', label: 'Who assesses?', type: 'select', options: users, none: 'Head of department', half: true },
    { name: 'pass_mark', label: 'Pass mark (%)', type: 'number', min: '1', max: '100', required: true, half: true },
    { name: 'due_on', label: 'Result by', type: 'date', min: isoDate(), half: true },
    { name: 'instructions', label: 'What should they look at?', type: 'textarea', rows: 3 },
];
