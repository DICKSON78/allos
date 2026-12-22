import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { CandidateLink, RecruitmentNav, candidateFields } from '@/components/office/recruitment';
import type { Applicant } from '@/components/office/recruitment';
import { DataTable, FileLinks, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Filter = { status: string | null; vacancy: number | null; search: string | null };
type Props = { candidates: Paginated<Applicant>; filter: Filter; vacancies: Option[]; statuses: string[]; sources: string[] };

export default function Candidates({ candidates, filter, vacancies, statuses, sources }: Props) {
    const [search, setSearch] = useState(filter.search ?? '');
    const query = (f: Partial<Filter>) => Object.fromEntries(Object.entries({ ...filter, search, ...f }).filter(([, v]) => v)) as Record<string, string>;
    const go = (f: Partial<Filter>) => router.get('/office/candidates', query(f), { preserveState: true, preserveScroll: true });

    return (
        <>
            <PageHeader title={t('Candidates')} subtitle={t('Everybody who applied, for every vacancy')} icon="Users">
                <a href={`/office/candidates/export?${new URLSearchParams(query({}))}`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> CSV</a>
                {vacancies.length > 0 && <FormDialog trigger={t('Add candidate')} icon="UserPlus" title={t('Add candidate')} fields={candidateFields(sources, vacancies)} initial={{ source: 'referral' }} action="/office/candidates" />}
            </PageHeader>
            <RecruitmentNav />
            <form
                className="mb-4 flex flex-wrap items-center gap-2.5"
                onSubmit={(e: FormEvent) => {
                    e.preventDefault();
                    go({});
                }}
            >
                <input type="search" className="form-input max-w-64" placeholder={t('Name, email or phone')} aria-label={t('Name, email or phone')} value={search} onChange={(e) => setSearch(e.target.value)} />
                <select className="form-select w-auto! max-w-full" aria-label={t('Vacancy')} value={filter.vacancy ?? ''} onChange={(e) => go({ vacancy: Number(e.target.value) || null })}>
                    <option value="">{t('All vacancies')}</option>
                    {vacancies.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
                </select>
                <select className="form-select w-auto!" aria-label={t('Status')} value={filter.status ?? ''} onChange={(e) => go({ status: e.target.value || null })}>
                    <option value="">{t('All statuses')}</option>
                    {statuses.map((s) => <option key={s} value={s}>{label(s)}</option>)}
                </select>
                <button type="submit" className="btn-outline"><Icon name="MagnifyingGlass" size={16} /> {t('Search')}</button>
            </form>
            <DataTable
                rows={candidates.data}
                empty={t('No candidates found.')}
                icon="Users"
                columns={[
                    { label: 'Name', cell: (c) => <CandidateLink id={c.id}>{c.name}</CandidateLink> },
                    { label: 'Contact', cell: (c) => <>{c.email}<span className="block text-xs text-(--o-muted)">{c.phone}</span></> },
                    { label: 'Vacancy', cell: (c) => c.vacancy.title },
                    { label: 'CV', cell: (c) => (c.cv ? <FileLinks files={[c.cv]} /> : '–') },
                    { label: 'Source', cell: (c) => label(c.source) },
                    { label: 'Applied', cell: (c) => formatDate(c.created_at) },
                    { label: 'Status', cell: (c) => <Status value={c.status} /> },
                ]}
            />
            <Pagination page={candidates} />
        </>
    );
}
