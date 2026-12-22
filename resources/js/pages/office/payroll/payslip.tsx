import { Icon } from '@/components/icon';
import { tzs } from '@/components/office/payroll-nav';
import { PageHeader, Panel, Status } from '@/components/office/ui';
import { formatMonth } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Payslip as Slip } from '@/types/office';

type Props = {
    payslip: Slip & {
        days_paid: number;
        days_in_month: number;
        tax_status: string;
        payment_method: string;
        details: Record<string, string | null> | null;
        run: { id: number; month: string; status: string };
    };
};

export default function Payslip({ payslip: p }: Props) {
    const lines = (type: string) => p.lines.filter((l) => l.type === type);
    const details = Object.entries(p.details ?? {}).filter(([, v]) => v);

    return (
        <>
            <PageHeader
                title={p.name}
                subtitle={`${t('Payslip')}, ${formatMonth(p.run.month)}`}
                icon="FileText"
                back={`/office/payroll/runs/${p.run.id}`}
                badge={<Status value={p.run.status} />}
            >
                <a
                    href={`/office/payslips/${p.id}/pdf`}
                    className="btn-primary"
                >
                    <Icon name="DownloadSimple" size={16} />
                    {t('Download PDF')}
                </a>
            </PageHeader>
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('Earnings')} icon="Coins">
                    <Rows
                        rows={[
                            [
                                `${t('Basic salary')} (${p.days_paid}/${p.days_in_month} ${t('days')})`,
                                p.basic,
                            ],
                            ...lines('earning').map(
                                (l) => [l.name, l.amount] as [string, number],
                            ),
                        ]}
                        total={[t('Gross pay'), p.gross]}
                    />
                </Panel>
                <Panel title={t('Deductions')} icon="Receipt">
                    <Rows
                        rows={[
                            [
                                `PAYE (${label(p.tax_status)}, ${t('on')} ${tzs(p.taxable)})`,
                                p.paye,
                            ],
                            ['NSSF', p.nssf_employee],
                            ...(p.heslb
                                ? [['HESLB', p.heslb] as [string, number]]
                                : []),
                            ...lines('deduction').map(
                                (l) => [l.name, l.amount] as [string, number],
                            ),
                        ]}
                        total={[t('Total deductions'), p.gross - p.net]}
                    />
                </Panel>
                <Panel title={t('Net pay')} icon="Money">
                    <p className="text-3xl font-bold tabular-nums">
                        {tzs(p.net)}
                    </p>
                    <p className="mt-1 text-(--o-muted)">
                        {label(p.payment_method)}
                    </p>
                    <dl className="mt-4 grid grid-cols-2 gap-3">
                        {details.map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-xs text-(--o-muted)">
                                    {label(k)}
                                </dt>
                                <dd className="font-medium break-words">{v}</dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
                <Panel title={t('Paid by the company on top')} icon="Buildings">
                    <Rows
                        rows={[
                            ['NSSF', p.nssf_employer],
                            ['WCF', p.wcf],
                        ]}
                        total={[
                            t('Cost of this employee'),
                            p.gross + p.nssf_employer + p.wcf,
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

function Rows({
    rows,
    total,
}: {
    rows: [string, number][];
    total: [string, number];
}) {
    return (
        <dl className="divide-y divide-(--o-border)">
            {[...rows, total].map(([name, amount], i) => (
                <div
                    key={i}
                    className={`flex justify-between gap-4 py-2.5 ${i === rows.length ? 'font-semibold' : ''}`}
                >
                    <dt>{name}</dt>
                    <dd className="tabular-nums">{tzs(amount)}</dd>
                </div>
            ))}
        </dl>
    );
}
