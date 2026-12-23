import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { RecruitmentNav, linkClass } from '@/components/office/recruitment';
import type { Assessment } from '@/components/office/recruitment';
import { DataTable, PageHeader, Pagination, Panel, Status } from '@/components/office/ui';
import type { Column } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Row = Assessment & { candidate: { id: number; name: string; status: string }; vacancy: { id: number; title: string } };

export default function Assessments({ waiting, done }: { waiting: Row[]; done: Paginated<Row> }) {
    const mine = waiting.filter((a) => a.mine);
    const vacancies = [...new Map(mine.map((a) => [a.vacancy.id, a.vacancy])).values()];
    const who: Column<Row> = {
        label: 'Candidate',
        icon: 'User',
        cell: (a) => (
            <>
                <Link href={`/office/assessments/${a.id}`} className={linkClass}>{a.candidate.name}</Link>
                <span className="block text-xs text-(--o-muted)">{a.vacancy.title}</span>
            </>
        ),
    };

    return (
        <>
            <PageHeader title={t('Assessments')} subtitle={t('After the interviews, each department gives its results here')} icon="ClipboardText" />
            <RecruitmentNav />
            {vacancies.length > 0 && (
                <Panel title={t('Upload your results')} icon="UploadSimple" className="mb-5">
                    <p className="mb-3 text-(--o-muted)">{t('Download the table of a vacancy, fill in the scores and upload it again. For one candidate, open the name below.')}</p>
                    <ul className="divide-y divide-(--o-border)">
                        {vacancies.map((v) => (
                            <li key={v.id} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                                <span className="font-medium">{v.title} <span className="font-normal text-(--o-muted)">({mine.filter((a) => a.vacancy.id === v.id).length})</span></span>
                                <span className="inline-flex flex-wrap gap-1.5">
                                    <a href={`/office/assessments/template/${v.id}`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> {t('Table')}</a>
                                    <FormDialog
                                        trigger={t('Upload results')}
                                        icon="UploadSimple"
                                        small
                                        title={t('Upload results')}
                                        subtitle={t('A CSV file with the columns email, score and comment. Lines without a score stay open. If one line is wrong, nothing is saved.')}
                                        fields={[{ name: 'file', label: 'CSV file', type: 'file', required: true }]}
                                        action={`/office/assessments/import/${v.id}`}
                                        submit="Upload"
                                    />
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            <h2 className="mb-3 text-sm font-semibold">{t('Waiting for a result')}</h2>
            <DataTable
                rows={waiting}
                empty={t('Nobody is waiting for an assessment.')}
                icon="ClipboardText"
                columns={[
                    who,
                    { label: 'Department', cell: (a) => <>{a.department ?? '–'}<span className="block text-xs text-(--o-muted)">{a.person?.name}</span></> },
                    { label: 'Result by', cell: (a) => <span className={a.due_on && a.due_on < isoDate() ? 'text-(--o-danger)' : undefined}>{formatDate(a.due_on)}</span> },
                    { label: 'Actions', className: 'text-right', cell: (a) => a.mine && <Link href={`/office/assessments/${a.id}`} className="btn-primary btn-xs">{t('Enter result')}</Link> },
                ]}
            />
            <h2 className="mt-6 mb-3 text-sm font-semibold">{t('Results')}</h2>
            <DataTable
                rows={done.data}
                empty={t('No results yet.')}
                icon="ClipboardText"
                columns={[
                    who,
                    { label: 'Department', cell: (a) => a.department ?? '–' },
                    { label: 'Score', className: 'text-right tabular-nums', cell: (a) => `${a.score}%` },
                    { label: 'Result', cell: (a) => a.result && <Status value={a.result} /> },
                    { label: 'Given', cell: (a) => <>{formatDate(a.submitted_at)}<span className="block text-xs text-(--o-muted)">{a.submitted_by}</span></> },
                    { label: 'Candidate now', cell: (a) => <Status value={a.candidate.status} /> },
                ]}
            />
            <Pagination page={done} />
        </>
    );
}
