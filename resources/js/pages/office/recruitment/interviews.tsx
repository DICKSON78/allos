import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { RecruitmentNav, interviewTime, linkClass } from '@/components/office/recruitment';
import type { Interview } from '@/components/office/recruitment';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { label, t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Row = Interview & { candidate: { id: number; name: string; status: string }; vacancy: string };

export default function Interviews({ waiting, coming, past }: { waiting: number[]; coming: Row[]; past: Paginated<Row> }) {
    const table = (rows: Row[], empty: string) => (
        <DataTable
            rows={rows}
            empty={empty}
            icon="ChatsCircle"
            columns={[
                { label: 'When', cell: (i) => <Link href={`/office/interviews/${i.id}`} className={linkClass}>{interviewTime(i)}</Link> },
                { label: 'Candidate', cell: (i) => <>{i.candidate.name}<span className="block text-xs text-(--o-muted)">{i.vacancy}</span></> },
                { label: 'Kind', cell: (i) => [label(i.kind), i.room?.name].filter(Boolean).join(', ') },
                { label: 'Interviewers', cell: (i) => i.interviewers.map((x) => x.name).join(', ') },
                { label: 'Points', cell: (i) => t(':done of :all', { done: i.interviewers.filter((x) => x.done).length, all: i.interviewers.length }) },
                { label: 'Status', cell: (i) => <Status value={i.status} /> },
            ]}
        />
    );

    return (
        <>
            <PageHeader title={t('Interviews')} subtitle={t('Who we meet, when, and the points of the interviewers')} icon="ChatsCircle" />
            <RecruitmentNav />
            {waiting.length > 0 && (
                <p className="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    <Icon name="ClipboardText" size={18} />
                    {t('Interviews waiting for your points: :count.', { count: waiting.length })}
                    <Link href={`/office/interviews/${waiting[0]}`} className="font-medium underline">{t('Give points')}</Link>
                </p>
            )}
            <h2 className="mb-3 text-base font-semibold">{t('Coming')}</h2>
            {table(coming, t('No interviews planned.'))}
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('Earlier')}</h2>
            {table(past.data, t('No interviews yet.'))}
            <Pagination page={past} />
        </>
    );
}
