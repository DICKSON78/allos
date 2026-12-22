import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/office/form';
import { RecruitmentNav, linkClass, vacancyFields } from '@/components/office/recruitment';
import type { Vacancy, VacancyChoices } from '@/components/office/recruitment';
import { DataTable, PageHeader, StatTile, Status, Tabs } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

const right = 'text-right tabular-nums';

export default function Vacancies({ vacancies, interviews, ...choices }: VacancyChoices & { vacancies: Vacancy[]; interviews: number }) {
    const [view, setView] = useState<'open' | 'closed'>('open');
    const open = vacancies.filter((v) => v.display_status !== 'closed');
    const sum = (key: 'open_count' | 'new_count') => vacancies.reduce((n, v) => n + (v[key] ?? 0), 0);

    return (
        <>
            <PageHeader title={t('Recruitment')} subtitle={t('Vacancies, from the advert to the new colleague')} icon="Briefcase">
                <FormDialog
                    trigger={t('New vacancy')}
                    icon="Plus"
                    title={t('New vacancy')}
                    fields={vacancyFields(choices)}
                    initial={{ location: 'Dar es Salaam', openings: 1, criteria: choices.defaults.join('\n') }}
                    action="/office/vacancies"
                    wide
                />
            </PageHeader>
            <RecruitmentNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Places to fill')} value={open.reduce((n, v) => n + Math.max(v.openings - v.hired_count, 0), 0)} icon="Briefcase" />
                <StatTile name={t('Not looked at yet')} value={sum('new_count')} icon="Tray" href="/office/candidates?status=received" />
                <StatTile name={t('Candidates in progress')} value={sum('open_count')} icon="Users" href="/office/candidates" />
                <StatTile name={t('Interviews in the next 7 days')} value={interviews} icon="CalendarCheck" href="/office/interviews" />
            </div>
            <Tabs
                name={t('Show')}
                active={view}
                onChange={setView}
                items={[
                    { key: 'open', label: 'Current', icon: 'Briefcase' },
                    { key: 'closed', label: 'Closed', icon: 'Archive' },
                ]}
            />
            <div className="mt-4">
                <DataTable
                    rows={view === 'open' ? open : vacancies.filter((v) => v.display_status === 'closed')}
                    empty={view === 'open' ? t('No vacancies. Add one to start looking for people.') : t('No closed vacancies.')}
                    icon="Briefcase"
                    columns={[
                        {
                            label: 'Job title',
                            cell: (v) => (
                                <Link href={`/office/vacancies/${v.id}`} className={linkClass}>
                                    {v.title}
                                    <span className="block text-xs font-normal text-(--o-muted)">{[label(v.type), v.location].join(' · ')}</span>
                                </Link>
                            ),
                        },
                        { label: 'Responsible', cell: (v) => v.owner?.name ?? '–' },
                        { label: 'Closing date', cell: (v) => formatDate(v.closes_on) },
                        {
                            label: 'Applications',
                            className: right,
                            cell: (v) => (
                                <>
                                    {v.applications_count}
                                    {!!v.new_count && <span className="badge badge-info ml-2">{t(':count new', { count: v.new_count })}</span>}
                                </>
                            ),
                        },
                        { label: 'Hired', className: right, cell: (v) => t(':hired of :places', { hired: v.hired_count, places: v.openings }) },
                        { label: 'Status', cell: (v) => <Status value={v.display_status} /> },
                    ]}
                />
            </div>
        </>
    );
}
