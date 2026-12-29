import { DndContext, DragOverlay, KeyboardSensor, PointerSensor, TouchSensor, closestCorners, useDraggable, useDroppable, useSensor, useSensors } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { QuestionEditor, questionKinds } from '@/components/office/question-editor';
import { CandidateLink, RecruitmentNav, RejectDialog, assessmentFields, candidateFields, named, stages, vacancyFields, vacancyValues } from '@/components/office/recruitment';
import type { Vacancy, VacancyChoices } from '@/components/office/recruitment';
import { ActionButton, DataTable, PageHeader, StatTile, Status, Tabs, showErrors } from '@/components/office/ui';
import { formatDate, formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/office';

type Candidate = {
    id: number;
    name: string;
    email: string;
    phone: string;
    status: string;
    source: string;
    closed_reason: string | null;
    stage_at: string | null;
    created_at: string;
    rating: number | null;
    offer: string | null;
    next: string | null;
    assessment: string | null;
};

type Props = VacancyChoices & { vacancy: Vacancy; candidates: Candidate[]; canMail: boolean; departments: Option[]; departmentId: number | null; users: Option[]; passMark: number };

const days = (from: string | null) => Math.floor((Date.now() - new Date(from ?? Date.now()).getTime()) / 86_400_000);

export default function VacancyPage(props: Props) {
    const { vacancy: v, candidates, canMail, reasons, sources } = props;
    const [view, setView] = useState<'board' | 'list' | 'advert'>('board');
    const [query, setQuery] = useState('');
    const url = `/office/vacancies/${v.id}`;
    const shown = candidates.filter((c) => [c.name, c.email, c.phone].join(' ').toLowerCase().includes(query.toLowerCase()));
    const waiting = candidates.filter((c) => stages.includes(c.status));
    const toAssess = candidates.filter((c) => c.status === 'interview' && !c.assessment).length;

    return (
        <>
            <PageHeader title={v.title} subtitle={[v.location, label(v.type), v.department].filter(Boolean).join(' · ')} icon="Briefcase" back="/office/vacancies" badge={<Status value={v.display_status} />}>
                {v.published && (
                    <a href={`/careers/${v.slug}`} target="_blank" rel="noopener" className="btn-outline btn-xs">
                        <Icon name="Globe" size={14} /> {t('See the advert')}
                    </a>
                )}
                <FormDialog trigger={t('Edit')} icon="PencilSimple" small variant="outline" title={t('Edit vacancy')} fields={vacancyFields(props)} initial={vacancyValues(v)} action={url} method="put" wide />
                {v.closed_at ? (
                    <ActionButton href={`${url}/toggle`} icon="ArrowClockwise">{t('Open again')}</ActionButton>
                ) : (
                    <ActionButton href={`${url}/toggle`} icon="Archive" confirm={t('Close this vacancy? The advert leaves the website and nobody else can apply.')}>{t('Close')}</ActionButton>
                )}
                <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this vacancy with all its applications, interviews and files?')} />
                <FormDialog trigger={t('Add candidate')} icon="UserPlus" small title={t('Add candidate')} fields={candidateFields(sources)} initial={{ source: 'referral' }} extra={{ vacancy_id: v.id }} action="/office/candidates" />
            </PageHeader>
            <RecruitmentNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Applications')} value={v.applications_count} icon="Users" />
                <StatTile name={t('Still in progress')} value={waiting.length} icon="Hourglass" />
                <StatTile name={t('Hired')} value={t(':hired of :places', { hired: v.hired_count, places: v.openings })} icon="Handshake" />
                <StatTile name={t('Closing date')} value={formatDate(v.closes_on)} icon="CalendarBlank" />
            </div>
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <Tabs
                    name={t('View')}
                    active={view}
                    onChange={setView}
                    items={[
                        { key: 'board', label: 'Board', icon: 'Kanban' },
                        { key: 'list', label: 'List', icon: 'ListChecks' },
                        { key: 'advert', label: 'Advert', icon: 'FileText' },
                    ]}
                />
                {view !== 'advert' && <input type="search" className="form-input max-w-56" placeholder={t('Find a candidate')} aria-label={t('Find a candidate')} value={query} onChange={(e) => setQuery(e.target.value)} />}
                {toAssess > 0 && (
                    <FormDialog
                        trigger={t('Send :count to a department', { count: toAssess })}
                        icon="ClipboardText"
                        small
                        title={t('Send the interviewed candidates to a department')}
                        subtitle={t('The department puts its results into the system, one by one or as a table. Only those who pass can be hired.')}
                        fields={assessmentFields(props.departments, props.users)}
                        initial={{ department_id: props.departmentId, pass_mark: props.passMark }}
                        action={`${url}/assessments`}
                        submit="Send"
                    />
                )}
                {v.closed_at && waiting.length > 0 && (
                    <FormDialog
                        trigger={t('Reject the other :count', { count: waiting.length })}
                        icon="XCircle"
                        small
                        variant="outline"
                        title={t('Reject everybody still waiting')}
                        subtitle={t('Candidates with an open job offer are left out.')}
                        fields={[
                            { name: 'reason', label: 'Reason', type: 'select', options: named(reasons), required: true },
                            ...(canMail ? ([{ name: 'email', label: 'Send the usual polite email', type: 'checkbox' }] as FieldDef[]) : []),
                        ]}
                        initial={{ reason: 'position_filled' }}
                        action={`${url}/reject-rest`}
                        submit="Reject"
                    />
                )}
            </div>
            {view === 'board' && <Board candidates={shown} reasons={reasons} canMail={canMail} />}
            {view === 'list' && (
                <DataTable
                    rows={shown}
                    empty={t('Nobody has applied yet.')}
                    icon="Users"
                    columns={[
                        { label: 'Name', cell: (c) => <CandidateLink id={c.id}>{c.name}<span className="block text-xs font-normal text-(--o-muted)">{c.email}</span></CandidateLink> },
                        { label: 'Source', cell: (c) => label(c.source) },
                        { label: 'Applied', cell: (c) => formatDate(c.created_at) },
                        { label: 'Interview', cell: (c) => formatDateTime(c.next) },
                        { label: 'Points', className: 'text-right tabular-nums', cell: (c) => c.rating?.toFixed(1) ?? '–' },
                        { label: 'Assessment', cell: (c) => (c.assessment ? <Status value={c.assessment} /> : '–') },
                        { label: 'Status', cell: (c) => <><Status value={c.status} />{c.closed_reason && <span className="block text-xs text-(--o-muted)">{label(c.closed_reason)}</span>}</> },
                    ]}
                />
            )}
            {view === 'advert' && (
                <div className="grid items-start gap-5 xl:grid-cols-[1fr_340px]">
                    <div className="card break-words">
                        {v.summary && <p className="mb-4 text-base font-medium">{v.summary}</p>}
                        <p className="whitespace-pre-line">{v.body}</p>
                    </div>
                    <div className="grid min-w-0 gap-5">
                        <div className="card">
                            <div className="flex flex-wrap items-center justify-between gap-2.5">
                                <h2 className="card-title">{t('Questions for applicants')}</h2>
                                <QuestionEditor questions={v.questions} kinds={props.kinds} action={`${url}/questions`} />
                            </div>
                            {v.questions.length === 0 && <p className="mt-3 text-(--o-muted)">{t('No questions. Applicants send their profile, a message and a CV.')}</p>}
                            <ol className="mt-3 list-decimal space-y-1.5 pl-5">{v.questions.map((q) => <li key={q.text}>{q.text} <span className="text-xs text-(--o-muted)">({[t(questionKinds[q.kind] ?? q.kind), q.required && t('must be answered')].filter(Boolean).join(', ')})</span></li>)}</ol>
                        </div>
                        <div className="card">
                            <h2 className="card-title">{t('What interviewers give points for')}</h2>
                            <ul className="mt-3 list-disc space-y-1.5 pl-5">{v.criteria.map((c) => <li key={c}>{c}</li>)}</ul>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

function Board({ candidates: saved, reasons, canMail }: { candidates: Candidate[]; reasons: string[]; canMail: boolean }) {
    // While a move is being saved, show it straight away.
    const [draft, setDraft] = useState<Candidate[] | null>(null);
    const [dragging, setDragging] = useState<Candidate | null>(null);
    const [rejecting, setRejecting] = useState<Candidate | null>(null);
    const candidates = draft ?? saved;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 6 } }),
        useSensor(KeyboardSensor),
    );
    const drop = ({ active, over }: DragEndEvent) => {
        setDragging(null);
        const candidate = candidates.find((c) => c.id === active.id);
        const status = over && String(over.id);

        if (!candidate || !status || status === candidate.status) {
            return;
        }

        if (status === 'rejected') {
            setRejecting(candidate);

            return;
        }

        const url = `/office/candidates/${candidate.id}`;

        // Hiring creates the employee, and that needs a few more answers.
        if (status === 'hired') {
            router.visit(url);

            return;
        }

        setDraft(candidates.map((c) => (c.id === candidate.id ? { ...c, status } : c)));
        router.post(`${url}/move`, { status }, {
            preserveScroll: true,
            preserveState: true,
            onError: showErrors,
            onFinish: () => setDraft(null),
        });
    };

    return (
        <>
            <DndContext
                sensors={sensors}
                collisionDetection={closestCorners}
                onDragStart={({ active }) => setDragging(candidates.find((c) => c.id === active.id) ?? null)}
                onDragCancel={() => setDragging(null)}
                onDragEnd={drop}
            >
                <div className="-mx-1 flex gap-4 overflow-x-auto px-1 pb-4">
                    {[...stages, 'hired', 'rejected'].map((status) => {
                        const items = candidates.filter((c) => c.status === status);

                        return (
                            <Column key={status} id={status} count={items.length}>
                                {items.map((c) => <DraggableCard key={c.id} candidate={c} />)}
                            </Column>
                        );
                    })}
                </div>
                <DragOverlay>{dragging && <Card candidate={dragging} lifted />}</DragOverlay>
            </DndContext>
            <RejectDialog target={rejecting && { name: rejecting.name, action: `/office/candidates/${rejecting.id}/reject` }} reasons={reasons} canMail={canMail} onClose={() => setRejecting(null)} />
        </>
    );
}

function Column({ id, count, children }: { id: string; count: number; children: ReactNode }) {
    const { setNodeRef, isOver } = useDroppable({ id });

    return (
        <section ref={setNodeRef} aria-label={label(id)} className={cn('min-h-64 w-72 shrink-0 rounded-2xl border border-transparent bg-[#e9eff7] p-3', isOver && 'border-(--o-primary)')}>
            <h2 className="mb-3 flex items-center justify-between gap-2 px-1 text-[13px] font-semibold">
                {label(id)}
                <span className="rounded-full bg-white px-2 py-0.5 text-xs text-(--o-muted)">{count}</span>
            </h2>
            <div className="space-y-2.5">{children}</div>
        </section>
    );
}

function DraggableCard({ candidate }: { candidate: Candidate }) {
    const drag = useDraggable({ id: candidate.id, disabled: candidate.status === 'hired' });

    return (
        <div
            ref={drag.setNodeRef}
            {...drag.listeners}
            {...drag.attributes}
            role="group"
            aria-label={candidate.name}
            className={cn('rounded-xl focus-visible:outline-2 focus-visible:outline-(--o-primary)', drag.isDragging && 'opacity-30')}
        >
            <Card candidate={candidate} />
        </div>
    );
}

function Card({ candidate: c, lifted }: { candidate: Candidate; lifted?: boolean }) {
    const age = days(c.stage_at);

    return (
        <article className={cn('rounded-xl border border-(--o-border) bg-white p-3.5', lifted && 'rotate-2 shadow-xl')}>
            <Link href={`/office/candidates/${c.id}`} draggable={false} className="font-medium break-words hover:text-(--o-primary)">{c.name}</Link>
            <p className="text-xs break-words text-(--o-muted)">{c.closed_reason ? label(c.closed_reason) : `${label(c.source)} · ${c.phone}`}</p>
            <div className="mt-2.5 flex flex-wrap items-center gap-2.5 text-xs text-(--o-muted)">
                {c.next && <span className="inline-flex items-center gap-1"><Icon name="CalendarBlank" /> {formatDateTime(c.next)}</span>}
                {c.rating !== null && <span className="inline-flex items-center gap-1" title={t('Average points of the interviewers')}><Icon name="Gauge" /> {c.rating.toFixed(1)}</span>}
                {c.assessment && <Status value={c.assessment} />}
                {c.offer && <Status value={c.offer} />}
                {stages.includes(c.status) && (
                    <span className={cn('ml-auto', age >= 14 && 'text-(--o-danger)')} title={t('Days in this stage')}>
                        {age === 0 ? t('today') : t(':days d', { days: age })}
                    </span>
                )}
            </div>
        </article>
    );
}
