import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AssessmentResult } from '@/components/office/assessment-result';
import { Facts } from '@/components/office/finance';
import { FormFields } from '@/components/office/form';
import type { FormValues } from '@/components/office/form';
import { CandidateLink, RecruitmentNav, ScoreTable } from '@/components/office/recruitment';
import type { Assessment, Interview } from '@/components/office/recruitment';
import { ActionButton, Empty, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment } from '@/types/office';

type Props = {
    assessment: Assessment;
    candidate: { id: number; name: string; status: string; message: string | null; cv: Attachment | null; open: boolean };
    vacancy: { id: number; title: string; body: string };
    cards: Interview['scorecards'];
};

export default function AssessmentPage({ assessment: a, candidate, vacancy, cards }: Props) {
    const { can } = usePage().props.auth;
    const answers = a.mine && candidate.open;

    return (
        <>
            <PageHeader title={candidate.name} subtitle={`${vacancy.title} · ${a.department ?? ''}`} icon="ClipboardText" back="/office/assessments" badge={<Status value={a.result ?? 'assessing'} />} />
            <RecruitmentNav />
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    {a.submitted_at && <Panel title={t('Result')} icon="Gauge"><AssessmentResult assessment={a} /></Panel>}
                    {answers && <Panel title={a.submitted_at ? t('Change the result') : t('Your result')} icon="ClipboardText"><ResultForm key={a.submitted_at} assessment={a} /></Panel>}
                    {!a.submitted_at && !answers && <Panel title={t('Result')} icon="Gauge"><Empty icon="Hourglass" message={t('Waiting for :person.', { person: a.person?.name ?? '–' })} /></Panel>}
                    <Panel title={t('What the interviewers gave')} icon="ChatsCircle">
                        {cards.length === 0 ? <Empty icon="ChatsCircle" message={t('No points from interviews.')} /> : <ScoreTable cards={cards} />}
                    </Panel>
                    <details className="card">
                        <summary className="cursor-pointer font-semibold">{t('Duties and requirements')}</summary>
                        <p className="mt-3 break-words whitespace-pre-line">{vacancy.body}</p>
                    </details>
                </div>
                <Panel title={t('Details')} icon="Info">
                    <Facts
                        rows={[
                            ['Candidate', can.includes('careers.manage') ? <CandidateLink key="c" id={candidate.id}>{candidate.name}</CandidateLink> : candidate.name],
                            ['CV', candidate.cv && <FileLinks files={[candidate.cv]} />],
                            ['Assessed by', a.person?.name],
                            ['Result by', a.due_on && formatDate(a.due_on)],
                            ['Pass mark', `${a.pass_mark}%`],
                        ]}
                    />
                    {[
                        [t('What to look at'), a.instructions],
                        [t('Message of the candidate'), candidate.message],
                    ].map(([k, v]) => v && (
                        <div key={k} className="mt-4 border-t border-(--o-border) pt-4">
                            <p className="text-xs text-(--o-muted)">{k}</p>
                            <p className="mt-1 break-words whitespace-pre-line">{v}</p>
                        </div>
                    ))}
                </Panel>
            </div>
        </>
    );
}

function ResultForm({ assessment: a }: { assessment: Assessment }) {
    const form = useForm<FormValues>({ score: a.score ?? '', comment: a.comment ?? '', file: null });
    const url = `/office/assessments/${a.id}`;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit}>
            <FormFields
                fields={[
                    { name: 'score', label: 'Score (%)', type: 'number', min: '0', max: '100', step: '0.01', required: true, half: true, hint: `From ${a.pass_mark}% the candidate passes.` },
                    { name: 'file', label: 'Answers or score sheet', type: 'file', half: true },
                    { name: 'comment', label: 'What did the department find?', type: 'textarea', rows: 5 },
                ]}
                data={form.data}
                errors={form.errors as Record<string, string>}
                onChange={(name, value) => form.setData(name, value)}
            />
            {a.files.length > 0 && (
                <ul className="mt-3 space-y-1.5">
                    {a.files.map((f) => (
                        <li key={f.id} className="flex items-center justify-between gap-3">
                            <FileLinks files={[f]} />
                            <ActionButton href={`${url}/files/${f.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this file?')} />
                        </li>
                    ))}
                </ul>
            )}
            <button type="submit" className="btn-primary mt-4" disabled={form.processing}>{form.processing ? t('Saving…') : t('Save result')}</button>
        </form>
    );
}
