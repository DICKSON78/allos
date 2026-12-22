import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { CandidateLink, RecruitmentNav, ScoreTable, interviewFields, interviewTime } from '@/components/office/recruitment';
import type { Interview } from '@/components/office/recruitment';
import { Empty, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { toLocalInput } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, Option } from '@/types/office';

type Props = {
    interview: Interview;
    candidate: { id: number; name: string; status: string; message: string | null; cv: Attachment | null; open: boolean };
    vacancy: { id: number; title: string; body: string; criteria: string[] };
    recommendations: string[];
    kinds: string[];
    users: Option[];
    rooms: Option[];
    canMail: boolean;
};

export default function InterviewPage(p: Props) {
    const { interview: i, candidate, vacancy } = p;
    const { user, can } = usePage().props.auth;
    const recruits = can.includes('careers.manage');
    const mine = i.scorecards.find((c) => c.user.id === user.id);
    const mayScore = i.mine && i.started && i.status !== 'no_show' && candidate.open;

    return (
        <>
            <PageHeader title={candidate.name} subtitle={`${vacancy.title} · ${interviewTime(i)}`} icon="ChatsCircle" back="/office/interviews" badge={<Status value={i.status} />}>
                {recruits && candidate.open && (
                    <FormDialog
                        trigger={t('Edit')}
                        icon="PencilSimple"
                        small
                        variant="outline"
                        title={t('Edit interview')}
                        fields={interviewFields(p)}
                        initial={{ kind: i.kind, starts_at: toLocalInput(i.starts_at), ends_at: toLocalInput(i.ends_at), room_id: i.room_id, link: i.link, agenda: i.agenda, attendee_ids: i.interviewers.map((x) => x.id) }}
                        action={`/office/interviews/${i.id}`}
                        method="put"
                    />
                )}
                {i.link && <a href={i.link} target="_blank" rel="noopener noreferrer" className="btn-primary btn-xs"><Icon name="VideoCamera" size={14} /> {t('Join online')}</a>}
            </PageHeader>
            <RecruitmentNav />
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    {i.mine && (mayScore || !mine) && (
                        <Panel title={t('Your points')} icon="ClipboardText">
                            {mayScore ? <ScoreForm key={mine?.id ?? 0} {...p} mine={mine} /> : <Empty icon="Clock" message={!i.started ? t('You can give points from the start of the interview.') : t('This application is closed, or the candidate did not come.')} />}
                        </Panel>
                    )}
                    {(!i.mine || !!mine || !mayScore) && (
                        <Panel title={t('Points of the interviewers')} icon="Gauge">
                            {i.scorecards.length === 0 ? <Empty icon="Gauge" message={t('Nobody has given points yet.')} /> : <ScoreTable cards={i.scorecards} />}
                        </Panel>
                    )}
                    {i.hidden > 0 && <p className="text-xs text-(--o-muted)">{t('You see the points of the others after giving your own.')}</p>}
                    <details className="card">
                        <summary className="cursor-pointer font-semibold">{t('Duties and requirements')}</summary>
                        <p className="mt-3 break-words whitespace-pre-line">{vacancy.body}</p>
                    </details>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Interview')} icon="Info">
                        <Facts
                            rows={[
                                ['Candidate', recruits ? <CandidateLink key="c" id={candidate.id}>{candidate.name}</CandidateLink> : candidate.name],
                                ['CV', candidate.cv && <FileLinks files={[candidate.cv]} />],
                                ['When', interviewTime(i)],
                                ['Kind', label(i.kind)],
                                ['Room', i.room?.name],
                                ['Interviewers', i.interviewers.map((x) => x.name).join(', ')],
                            ]}
                        />
                        {[
                            [t('Notes for the interviewers'), i.agenda],
                            [t('Message of the candidate'), candidate.message],
                        ].map(([k, v]) => v && (
                            <div key={k} className="mt-4 border-t border-(--o-border) pt-4">
                                <p className="text-xs text-(--o-muted)">{k}</p>
                                <p className="mt-1 break-words whitespace-pre-line">{v}</p>
                            </div>
                        ))}
                    </Panel>
                </div>
            </div>
        </>
    );
}

function ScoreForm({ interview, vacancy, recommendations, mine }: Props & { mine?: Interview['scorecards'][number] }) {
    const form = useForm<{ scores: (number | null)[]; recommendation: string; comment: string }>({
        scores: vacancy.criteria.map((c) => mine?.scores[c] ?? null),
        recommendation: mine?.recommendation ?? '',
        comment: mine?.comment ?? '',
    });
    const errors = Object.values(form.errors) as string[];
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/office/interviews/${interview.id}/score`, { preserveScroll: true });
    };
    const pick = 'grid h-9 cursor-pointer place-items-center rounded-full border text-sm font-medium has-focus-visible:outline-2 has-focus-visible:outline-(--o-primary)';
    const on = (active: boolean) => (active ? 'border-(--o-primary) bg-(--o-primary) text-white' : 'border-(--o-border) bg-white hover:border-(--o-primary)');

    return (
        <form onSubmit={submit} className="space-y-4">
            <p className="text-xs text-(--o-muted)">{t('1 is weak, 3 is good enough for the job, 5 is excellent.')}</p>
            {vacancy.criteria.map((c, n) => (
                <fieldset key={c} className="flex flex-wrap items-center justify-between gap-2">
                    <legend className="contents"><span className="min-w-40 flex-1 font-medium">{c}</span></legend>
                    <span className="flex gap-1.5">
                        {[1, 2, 3, 4, 5].map((v) => (
                            <label key={v} className={cn(pick, 'w-9', on(form.data.scores[n] === v))}>
                                <input type="radio" required className="sr-only" name={`score-${n}`} checked={form.data.scores[n] === v} onChange={() => form.setData('scores', form.data.scores.map((s, i) => (i === n ? v : s)))} />
                                {v}
                            </label>
                        ))}
                    </span>
                </fieldset>
            ))}
            <fieldset>
                <legend className="form-label">{t('Should we hire this person?')}</legend>
                <span className="mt-1 flex flex-wrap gap-1.5">
                    {recommendations.map((r) => (
                        <label key={r} className={cn(pick, 'px-4', on(form.data.recommendation === r))}>
                            <input type="radio" required className="sr-only" name="recommendation" checked={form.data.recommendation === r} onChange={() => form.setData('recommendation', r)} />
                            {label(r)}
                        </label>
                    ))}
                </span>
            </fieldset>
            <label className="block">
                <span className="form-label block">{t('What did you see?')}</span>
                <textarea className="form-textarea" rows={4} maxLength={5000} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
            </label>
            {errors.map((e) => <p key={e} role="alert" className="text-xs text-(--o-danger)">{e}</p>)}
            <button type="submit" className="btn-primary" disabled={form.processing || !form.isDirty}>{mine ? t('Change my points') : t('Save my points')}</button>
        </form>
    );
}
