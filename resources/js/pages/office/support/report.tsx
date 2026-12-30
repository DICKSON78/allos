import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { Facts, MonthBars, right } from '@/components/office/finance';
import { Stars, SupportNav } from '@/components/office/support';
import { DataTable, Empty, PageHeader, Panel, StatTile, Status } from '@/components/office/ui';
import type { Column } from '@/components/office/ui';
import { formatMinutes, formatMonth } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Numbers = { count: number; solved: number; open: number; answer: number | null; solution: number | null; answer_ok: number | null; solution_ok: number | null; minutes: number; stars: number | null; rated: number };
type Props = {
    month: string;
    all: Numbers;
    months: { month: string; a: number; b: number }[];
    kinds: Record<string, number>;
    channels: Record<string, number>;
    priorities: ({ id: string } & Numbers)[];
    clients: ({ id: number; name: string } & Numbers)[];
    people: ({ id: number; name: string } & Numbers)[];
    comments: { id: number; number: string; name: string; client: string | null; rating: number; rating_note: string | null }[];
};

const time = (m: number | null) => (m === null ? '–' : t(':time h', { time: formatMinutes(m) }));
const percent = (n: number | null) => (n === null ? '–' : `${n}%`);

const columns = <T extends Numbers>(): Column<T>[] => [
    { label: 'Tickets', className: right, cell: (r) => r.count },
    { label: 'Solved', className: right, cell: (r) => r.solved },
    { label: 'First answer', className: right, cell: (r) => time(r.answer) },
    { label: 'Answer in time', className: right, cell: (r) => percent(r.answer_ok) },
    { label: 'Solution', className: right, cell: (r) => time(r.solution) },
    { label: 'Solved in time', className: right, cell: (r) => percent(r.solution_ok) },
];
const more = <T extends Numbers>(): Column<T>[] => [
    { label: 'Hours worked', className: right, cell: (r) => (r.minutes ? formatMinutes(r.minutes) : '–') },
    { label: 'Stars', className: right, cell: (r) => r.stars ?? '–' },
];

export default function SupportReport(p: Props) {
    const [y, m] = p.month.split('-').map(Number);
    const shift = (n: number) => {
        const d = new Date(y, m - 1 + n);

        return `/office/support/report?month=${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    };

    return (
        <>
            <PageHeader title={t('Support report')} subtitle={t('Tickets that came in during :month. Times are working time.', { month: formatMonth(p.month) })} icon="ChartLineUp">
                <Link href={shift(-1)} className="btn-outline btn-xs" aria-label={t('Previous month')}><Icon name="CaretLeft" size={14} /></Link>
                <strong>{formatMonth(p.month)}</strong>
                <Link href={shift(1)} className="btn-outline btn-xs" aria-label={t('Next month')}><Icon name="CaretRight" size={14} /></Link>
                <a href={`/office/support/report/export?month=${p.month}`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> CSV</a>
            </PageHeader>
            <SupportNav />
            <div className="mb-5 grid grid-cols-2 gap-4 xl:grid-cols-4">
                <StatTile name={t('Tickets')} value={p.all.count} icon="Ticket" />
                <StatTile name={t('Answered in time')} value={percent(p.all.answer_ok)} icon="ChatCircleText" />
                <StatTile name={t('Solved in time')} value={percent(p.all.solution_ok)} icon="CheckCircle" />
                <StatTile name={t('Stars from clients')} value={p.all.stars ?? '–'} icon="Star" />
            </div>
            <div className="mb-5 grid items-start gap-5 *:min-w-0 xl:grid-cols-[1.5fr_1fr]">
                <Panel title={t('Twelve months')} icon="ChartBar"><MonthBars months={p.months} names={[t('Came in'), t('Solved')]} text={String} /></Panel>
                <Panel title={t('This month')} icon="Info">
                    <Facts
                        rows={[
                            ['First answer after', time(p.all.answer)],
                            ['Solution after', time(p.all.solution)],
                            ['Still open', String(p.all.open)],
                            ['Hours worked', p.all.minutes ? formatMinutes(p.all.minutes) : null],
                            ...Object.entries(p.kinds).map(([k, n]): [string, string] => [label(k), String(n)]),
                            ...Object.entries(p.channels).map(([k, n]): [string, string] => [t('By :channel', { channel: label(k) }), String(n)]),
                        ]}
                    />
                </Panel>
            </div>
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By priority')}</h2>
            <DataTable rows={p.priorities} empty="" columns={[{ label: 'Priority', cell: (r) => <Status value={r.id} /> }, ...columns<Props['priorities'][number]>()]} />
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By client')}</h2>
            <DataTable rows={p.clients} empty={t('No clients in this month.')} icon="Handshake" columns={[{ label: 'Client', cell: (r) => r.name }, ...columns<Props['clients'][number]>(), ...more<Props['clients'][number]>()]} />
            <h2 className="mt-6 mb-3 text-base font-semibold">{t('By person')}</h2>
            <DataTable rows={p.people} empty={t('Nobody had a ticket in this month.')} icon="Users" columns={[{ label: 'Name', cell: (r) => r.name }, ...columns<Props['people'][number]>(), ...more<Props['people'][number]>()]} />
            <div className="mt-6">
                <Panel title={t('What clients said')} icon="Star">
                    {p.comments.length === 0 && <Empty icon="Star" message={t('No stars in this month.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {p.comments.map((c) => (
                            <li key={c.id} className="py-3">
                                <Stars value={c.rating} />
                                {c.rating_note && <p className="mt-1 break-words">{c.rating_note}</p>}
                                <p className="mt-1 text-xs text-(--o-muted)">{[c.name, c.client !== c.name && c.client].filter(Boolean).join(', ')} · <Link href={`/office/support/${c.id}`} className="hover:underline">{c.number}</Link></p>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </>
    );
}
