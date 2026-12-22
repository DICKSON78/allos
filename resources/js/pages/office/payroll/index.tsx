import { Link, router, usePage } from '@inertiajs/react';
import { DonutChart } from '@/components/donut';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { PayrollNav, money, tzs } from '@/components/office/payroll-nav';
import {
    DataTable,
    Empty,
    PageHeader,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMonth } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { PayrollRun } from '@/types/office';

type Props = {
    year: number;
    runs: PayrollRun[];
    nextMonth: string;
    setup: {
        without_pay_details: number;
        on_payroll: number;
        salaries_waiting: number;
        loans_waiting: number;
    };
};

export const cost = (r: PayrollRun) =>
    (r.gross ?? 0) + (r.nssf_employer ?? 0) + (r.wcf ?? 0) + r.sdl;

export default function Payroll({ year, runs, nextMonth, setup }: Props) {
    const { can } = usePage().props.auth;
    const last = runs[0];

    return (
        <>
            <PageHeader
                title={t('Payroll')}
                subtitle={t('Salaries, tax and contributions, month by month')}
                icon="Money"
            >
                <a
                    href={`/office/payroll/years/${year}`}
                    className="btn-outline"
                >
                    <Icon name="DownloadSimple" size={16} />
                    {t('Year :year', { year })}
                </a>
                {can.includes('payroll.manage') && (
                    <FormDialog
                        trigger={t('Start a payroll')}
                        icon="Plus"
                        title={t('Start a payroll')}
                        subtitle={t(
                            'Payslips are calculated straight away. Nothing is final until somebody else approves it.',
                        )}
                        fields={[
                            {
                                name: 'month',
                                label: 'Month',
                                type: 'month',
                                required: true,
                            },
                        ]}
                        initial={{ month: nextMonth }}
                        action="/office/payroll/runs"
                        submit="Calculate"
                    />
                )}
            </PageHeader>
            <PayrollNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile
                    name={t('On the payroll')}
                    value={setup.on_payroll}
                    icon="UsersThree"
                    href="/office/payroll/employees"
                />
                <StatTile
                    name={t('Without pay details')}
                    value={setup.without_pay_details}
                    icon="WarningCircle"
                    href="/office/payroll/employees"
                />
                <StatTile
                    name={t('Salaries to approve')}
                    value={setup.salaries_waiting}
                    icon="ChartLineUp"
                    href="/office/payroll/salaries"
                />
                <StatTile
                    name={t('Loans to approve')}
                    value={setup.loans_waiting}
                    icon="Bank"
                    href="/office/loans"
                />
            </div>
            <div className="mb-5 grid gap-5 xl:grid-cols-2">
                <Panel
                    title={
                        last
                            ? t('Where the money goes, :month', {
                                  month: formatMonth(last.month),
                              })
                            : t('Where the money goes')
                    }
                    icon="Coins"
                >
                    {last?.gross ? (
                        <CostChart run={last} />
                    ) : (
                        <Empty
                            icon="Coins"
                            message={t('Shown after the first payroll.')}
                        />
                    )}
                </Panel>
                <Panel title={t('Cost per month')} icon="ChartBar">
                    <MonthlyCost runs={runs} />
                </Panel>
            </div>
            <div className="mb-3 flex items-center gap-2">
                {[-1, 1].map((by) => (
                    <button
                        key={by}
                        type="button"
                        className={`page-btn ${by === 1 ? 'order-3' : ''}`}
                        aria-label={t(by < 0 ? 'Previous year' : 'Next year')}
                        onClick={() =>
                            router.get('/office/payroll', { year: year + by })
                        }
                    >
                        <Icon name={by < 0 ? 'CaretLeft' : 'CaretRight'} />
                    </button>
                ))}
                <strong className="order-2 px-2">{year}</strong>
            </div>
            <DataTable
                rows={runs}
                icon="Money"
                empty={t('No payroll this year yet.')}
                columns={[
                    {
                        label: 'Month',
                        cell: (r) => (
                            <Link
                                href={`/office/payroll/runs/${r.id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {formatMonth(r.month)}
                            </Link>
                        ),
                    },
                    { label: 'Employees', cell: (r) => r.payslips_count },
                    {
                        label: 'Gross',
                        className: money,
                        cell: (r) => tzs(r.gross ?? 0),
                    },
                    {
                        label: 'Net',
                        className: money,
                        cell: (r) => tzs(r.net ?? 0),
                    },
                    {
                        label: 'Total cost',
                        className: money,
                        cell: (r) => tzs(cost(r)),
                    },
                    {
                        label: 'Status',
                        cell: (r) => (
                            <>
                                <Status value={r.status} />
                                {r.paid_on && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {formatDate(r.paid_on)}
                                    </p>
                                )}
                            </>
                        ),
                    },
                ]}
            />
        </>
    );
}

export function CostChart({ run }: { run: PayrollRun }) {
    const part = (name: string, value: number, color: string) => ({
        name: t(name),
        value,
        color,
        text: tzs(value),
    });

    return (
        <DonutChart
            label={t('Total cost')}
            total={`${(cost(run) / 1_000_000).toFixed(1)}M`}
            unit={t('TZS in total')}
            parts={[
                part('Net pay', run.net ?? 0, '#2c3892'),
                part('PAYE', run.paye ?? 0, '#109fe3'),
                part(
                    'NSSF, both parts',
                    (run.nssf_employee ?? 0) + (run.nssf_employer ?? 0),
                    '#8fd0f2',
                ),
                part('SDL and WCF', run.sdl + (run.wcf ?? 0), '#5b6fc7'),
                part(
                    'HESLB and other deductions',
                    (run.heslb ?? 0) + (run.other_deductions ?? 0),
                    '#c3cfe0',
                ),
            ]}
        />
    );
}

function MonthlyCost({ runs }: { runs: PayrollRun[] }) {
    const top = Math.max(...runs.map(cost), 1);

    return (
        <div className="flex h-52 items-end gap-2">
            {Array.from({ length: 12 }, (_, m) => {
                const run = runs.find((r) => Number(r.month.slice(5, 7)) === m + 1);
                const value = run ? cost(run) : 0;

                return (
                    <div
                        key={m}
                        className="flex h-full min-w-0 flex-1 flex-col justify-end text-center"
                        title={run && `${formatMonth(run.month)}: ${tzs(value)}`}
                    >
                        {value > 0 && (
                            <span className="mb-1 text-[11px] text-(--o-muted) tabular-nums">
                                {(value / 1_000_000).toFixed(1)}
                            </span>
                        )}
                        <div
                            className="mx-auto w-full max-w-8 rounded-t-[4px] bg-(--o-primary)"
                            style={{
                                height: value
                                    ? `${Math.max(2, (value / top) * 78)}%`
                                    : '2px',
                                opacity: value ? 1 : 0.15,
                            }}
                        />
                        <span className="mt-2 text-xs text-(--o-muted)">
                            {t(
                                new Date(2026, m).toLocaleDateString('en-GB', {
                                    month: 'short',
                                }),
                            ).slice(0, 3)}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}
