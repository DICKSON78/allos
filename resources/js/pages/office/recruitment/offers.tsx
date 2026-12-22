import { Link } from '@inertiajs/react';
import { StatusTabs, right } from '@/components/office/finance';
import { RecruitmentNav, linkClass } from '@/components/office/recruitment';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Offer = { id: number; number: string; job_title: string; salary: number; user: Person; candidate: string; vacancy: string; starts_on: string; valid_until: string; display_status: string };

export default function Offers({ offers, statuses, status }: { offers: Paginated<Offer>; statuses: string[]; status: string | null }) {
    return (
        <>
            <PageHeader title={t('Job offers')} subtitle={t('Prepared, approved, and signed by the candidate')} icon="FileText" />
            <RecruitmentNav />
            <StatusTabs all={statuses} current={status} href={(s) => `/office/offers${s ? `?status=${s}` : ''}`} />
            <DataTable
                rows={offers.data}
                empty={t('No job offers here. Prepare one on the page of the candidate.')}
                icon="FileText"
                columns={[
                    { label: 'Number', cell: (o) => <Link href={`/office/offers/${o.id}`} className={linkClass}>{o.number}</Link> },
                    { label: 'Candidate', cell: (o) => <>{o.candidate}<span className="block text-xs text-(--o-muted)">{o.job_title}</span></> },
                    { label: 'Basic salary', className: right, cell: (o) => formatMoney(o.salary, 'TZS') },
                    { label: 'First day', cell: (o) => formatDate(o.starts_on) },
                    { label: 'Answer by', cell: (o) => formatDate(o.valid_until) },
                    { label: 'Prepared by', cell: (o) => o.user.name },
                    { label: 'Status', cell: (o) => <Status value={o.display_status} /> },
                ]}
            />
            <Pagination page={offers} />
        </>
    );
}
