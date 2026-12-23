import { Filters } from '@/components/office/filters';
import { AuditNav } from '@/components/office/system';
import { DataTable, PageHeader, Pagination, Panel, StatTile, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Row = { id: number; guard: string; email: string | null; result: string; ip: string | null; device: string; created_at: string };
type Props = { rows: Paginated<Row>; filter: Record<string, string>; results: string[]; users: Option[]; wrong: number; busiest: { ip: string | null; n: number }[] };

const areas: Record<string, string> = { web: 'Office', applicant: 'Job applicants', client: 'Clients' };

export default function SignIns({ rows, filter, results, users, wrong, busiest }: Props) {
    return (
        <>
            <PageHeader title={t('Sign-ins')} subtitle={t('Who came in, from where, and who tried')} icon="SignIn" />
            <AuditNav />
            <div className="mb-5 grid items-start gap-5 lg:grid-cols-2">
                <StatTile name={t('Wrong passwords and codes, last 24 hours')} value={wrong} icon="WarningCircle" />
                <Panel title={t('Addresses with the most wrong tries this week')} icon="Globe">
                    {busiest.length ? (
                        <ul className="space-y-1">
                            {busiest.map((b) => (
                                <li key={b.ip} className="flex justify-between">
                                    <span>{b.ip ?? '–'}</span>
                                    <strong className="font-medium">{b.n}</strong>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-(--o-muted)">{t('None.')}</p>
                    )}
                </Panel>
            </div>
            <Filters
                url="/office/audit/sign-ins"
                value={filter}
                fields={[
                    { name: 'user', label: 'Person', type: 'select', none: t('Everybody'), options: users },
                    { name: 'result', label: 'Result', type: 'select', none: t('Anything'), options: results.map((r) => ({ id: r, name: label(r) })) },
                    { name: 'q', label: 'Email or address (IP)' },
                ]}
            />
            <DataTable
                rows={rows.data}
                icon="SignIn"
                empty={t('Nothing found.')}
                columns={[
                    { label: 'Time', cell: (r) => formatDateTime(r.created_at) },
                    {
                        label: 'Account',
                        cell: (r) => (
                            <>
                                <span className="font-medium">{r.email || '–'}</span>
                                <span className="block text-xs text-(--o-muted)">{t(areas[r.guard] ?? r.guard)}</span>
                            </>
                        ),
                    },
                    { label: 'Result', cell: (r) => <Status value={r.result} /> },
                    { label: 'Device', cell: (r) => r.device },
                    { label: 'Address', cell: (r) => r.ip },
                ]}
            />
            <Pagination page={rows} />
        </>
    );
}
