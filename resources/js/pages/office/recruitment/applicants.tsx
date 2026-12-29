import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { SkillList } from '@/components/office/applicant-profile';
import { RecruitmentNav, linkClass } from '@/components/office/recruitment';
import { DataTable, FileLinks, PageHeader, Pagination } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment, Paginated } from '@/types/office';

type Row = { id: number; name: string; email: string; phone: string; city: string | null; headline: string | null; skills: string[]; applications_count: number; created_at: string; cv: Attachment | null };
type Filter = { search: string | null; city: string | null; blocked: boolean };

export default function Applicants({ applicants, filter }: { applicants: Paginated<Row>; filter: Filter }) {
    const [search, setSearch] = useState(filter.search ?? '');
    const [city, setCity] = useState(filter.city ?? '');
    const go = (blocked: boolean) => router.get('/office/applicants', { ...(search && { search }), ...(city && { city }), ...(blocked && { blocked: 1 }) }, { preserveState: true, preserveScroll: true });

    return (
        <>
            <PageHeader title={t('Applicants')} subtitle={t('Everybody with an account in the applicant portal')} icon="IdentificationCard" />
            <RecruitmentNav />
            <form className="mb-4 flex flex-wrap items-center gap-2.5" onSubmit={(e: FormEvent) => { e.preventDefault(); go(filter.blocked); }}>
                <input type="search" className="form-input max-w-72" placeholder={t('Name, skill, school or employer')} aria-label={t('Search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                <input type="search" className="form-input max-w-44" placeholder={t('City')} aria-label={t('City')} value={city} onChange={(e) => setCity(e.target.value)} />
                <button type="submit" className="btn-outline">{t('Search')}</button>
                <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={filter.blocked} onChange={(e) => go(e.target.checked)} /> {t('Blocked accounts')}</label>
            </form>
            <DataTable
                rows={applicants.data}
                empty={t('Nobody found.')}
                icon="IdentificationCard"
                columns={[
                    { label: 'Name', cell: (a) => <Link href={`/office/applicants/${a.id}`} className={linkClass}>{a.name}<span className="block text-xs font-normal text-(--o-muted)">{a.headline ?? a.email}</span></Link> },
                    { label: 'City', cell: (a) => a.city ?? '–' },
                    { label: 'Skills', cell: (a) => (a.skills.length ? <SkillList skills={a.skills} /> : '–') },
                    { label: 'CV', cell: (a) => (a.cv ? <FileLinks files={[a.cv]} /> : '–') },
                    { label: 'Applications', className: 'text-right tabular-nums', cell: (a) => a.applications_count },
                    { label: 'Since', cell: (a) => formatDate(a.created_at) },
                ]}
            />
            <Pagination page={applicants} />
        </>
    );
}
