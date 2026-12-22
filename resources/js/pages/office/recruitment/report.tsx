import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { Facts, right } from '@/components/office/finance';
import { RecruitmentNav, linkClass } from '@/components/office/recruitment';
import { DataTable, Empty, PageHeader, Panel, StatTile } from '@/components/office/ui';
import { label, t } from '@/lib/i18n';

type Props = {
    year: number;
    funnel: { stage: string; count: number }[];
    open: number;
    hired: number;
    days: number | null;
    interviews: { held: number; no_show: number };
    offers: { sent: number; accepted: number; declined: number };
    sources: { id: string; applied: number; interviewed: number; hired: number }[];
    reasons: { id: string; count: number }[];
    vacancies: { id: number; title: string; openings: number; applied: number; interviewed: number; open: number; hired: number; days: number | null }[];
};

export default function RecruitmentReport(p: Props) {
    const all = p.funnel[0].count;
    const url = '/office/recruitment-report?year=';

    return (
        <>
            <PageHeader title={t('Recruitment report')} subtitle={t('People who applied in :year', { year: p.year })} icon="ChartLineUp">
                <Link href={`${url}${p.year - 1}`} className="btn-outline btn-xs" aria-label={t('Previous year')}><Icon name="CaretLeft" size={14} /></Link>
                <strong>{p.year}</strong>
                <Link href={`${url}${p.year + 1}`} className="btn-outline btn-xs" aria-label={t('Next year')}><Icon name="CaretRight" size={14} /></Link>
            </PageHeader>
            <RecruitmentNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Applications')} value={all} icon="Users" />
                <StatTile name={t('Hired')} value={p.hired} icon="Handshake" />
                <StatTile name={t('Average days to hire')} value={p.days ?? '–'} icon="Timer" />
                <StatTile name={t('Offers accepted')} value={p.offers.sent ? `${Math.round((p.offers.accepted / p.offers.sent) * 100)}%` : '–'} icon="FileText" />
            </div>
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Panel title={t('How far candidates came')} icon="Funnel">
                    {all === 0 ? (
                        <Empty icon="Users" message={t('Nobody applied in this year.')} />
                    ) : (
                        <ul className="space-y-3">
                            {p.funnel.map((f) => (
                                <li key={f.stage}>
                                    <p className="flex justify-between gap-3 text-sm">
                                        <span>{label(f.stage)}</span>
                                        <span className="font-medium tabular-nums">{f.count} · {Math.round((f.count / all) * 100)}%</span>
                                    </p>
                                    <div className="mt-1 h-3 rounded-[4px] bg-[#e9eff7]">
                                        <div className="h-3 rounded-[4px] bg-(--o-primary)" style={{ width: `${(f.count / all) * 100}%` }} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title={t('Interviews and offers')} icon="ChatsCircle">
                    <Facts
                        rows={[
                            ['Interviews held', String(p.interviews.held)],
                            ['Candidates who did not come', String(p.interviews.no_show)],
                            ['Offers sent', String(p.offers.sent)],
                            ['Offers accepted', String(p.offers.accepted)],
                            ['Offers declined', String(p.offers.declined)],
                            ['Still in progress', String(p.open)],
                        ]}
                    />
                </Panel>
            </div>
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By vacancy')}</h2>
            <DataTable
                rows={p.vacancies}
                empty={t('Nobody applied in this year.')}
                icon="Briefcase"
                columns={[
                    { label: 'Vacancy', cell: (v) => <Link href={`/office/vacancies/${v.id}`} className={linkClass}>{v.title}</Link> },
                    { label: 'Applied', className: right, cell: (v) => v.applied },
                    { label: 'Interviewed', className: right, cell: (v) => v.interviewed },
                    { label: 'In progress', className: right, cell: (v) => v.open },
                    { label: 'Hired', className: right, cell: (v) => t(':hired of :places', { hired: v.hired, places: v.openings }) },
                    { label: 'Days to hire', className: right, cell: (v) => v.days ?? '–' },
                ]}
            />
            <div className="mt-6 grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <DataTable
                    rows={p.sources}
                    empty={t('Nobody applied in this year.')}
                    icon="Globe"
                    columns={[
                        { label: 'How they heard about it', cell: (s) => label(s.id) },
                        { label: 'Applied', className: right, cell: (s) => s.applied },
                        { label: 'Interviewed', className: right, cell: (s) => s.interviewed },
                        { label: 'Hired', className: right, cell: (s) => s.hired },
                    ]}
                />
                <Panel title={t('Why candidates were rejected')} icon="XCircle">
                    {p.reasons.length === 0 ? <Empty message={t('Nothing in this year.')} /> : <Facts rows={p.reasons.map((r) => [label(r.id), String(r.count)])} />}
                </Panel>
            </div>
        </>
    );
}
