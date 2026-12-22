import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { DonutChart } from '@/components/donut';
import { Icon } from '@/components/icon';
import { Empty, PageHeader, Panel } from '@/components/office/ui';
import { formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Props = {
    from: string;
    to: string;
    reports: string[];
    projects: {
        id: number;
        name: string;
        tasks_count: number;
        done_count: number;
    }[];
    expenses: { category: string; currency: string; total: number | string }[];
    invoiced: { currency: string; total: number; paid: number }[];
};

export default function Reports({
    from,
    to,
    reports,
    projects,
    expenses,
    invoiced,
}: Props) {
    const [range, setRange] = useState({ from, to });
    const apply = (e: FormEvent) => {
        e.preventDefault();
        router.get('/office/reports', range);
    };
    const largest: Record<string, number> = {};
    expenses.forEach((x) => {
        largest[x.currency] = Math.max(
            largest[x.currency] ?? 0,
            Number(x.total),
        );
    });

    return (
        <>
            <PageHeader
                title={t('Reports')}
                subtitle={t('Totals for a period, and data to download')}
                icon="ChartLineUp"
            />
            <form
                onSubmit={apply}
                className="mb-5 flex flex-wrap items-end gap-3"
            >
                {(['from', 'to'] as const).map((k) => (
                    <label key={k}>
                        <span className="form-label">{label(k)}</span>
                        <input
                            type="date"
                            required
                            className="form-input"
                            value={range[k]}
                            onChange={(e) =>
                                setRange({ ...range, [k]: e.target.value })
                            }
                        />
                    </label>
                ))}
                <button type="submit" className="btn-primary mb-0.5">
                    {t('Show')}
                </button>
            </form>
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('Download as CSV')} icon="DownloadSimple">
                    <div className="flex flex-wrap gap-2">
                        {reports.map((r) => (
                            <a
                                key={r}
                                href={`/office/reports/${r}?from=${from}&to=${to}`}
                                className="btn-outline"
                            >
                                <Icon name="DownloadSimple" /> {label(r)}
                            </a>
                        ))}
                    </div>
                </Panel>
                {reports.includes('invoices') && (
                    <Panel title={t('Invoiced')} icon="Invoice">
                        {invoiced.length === 0 && (
                            <Empty message={t('Nothing in this period.')} />
                        )}
                        {invoiced.map((i) => (
                            <div key={i.currency} className="mb-4 last:mb-0">
                                <DonutChart
                                    label={t('Invoiced')}
                                    parts={[
                                        {
                                            name: t('Paid'),
                                            value: i.paid,
                                            text: formatMoney(
                                                i.paid,
                                                i.currency,
                                            ),
                                            color: '#2c3892',
                                        },
                                        {
                                            name: t('Not paid yet'),
                                            value: Math.max(0, i.total - i.paid),
                                            text: formatMoney(
                                                Math.max(0, i.total - i.paid),
                                                i.currency,
                                            ),
                                            color: '#8fd0f2',
                                        },
                                    ]}
                                    total={`${i.total ? Math.floor((i.paid / i.total) * 100) : 0}%`}
                                    unit={t('paid')}
                                />
                            </div>
                        ))}
                    </Panel>
                )}
                {reports.includes('expenses') && (
                    <Panel title={t('Approved expenses')} icon="Receipt">
                        {expenses.length === 0 && (
                            <Empty message={t('Nothing in this period.')} />
                        )}
                        <div className="space-y-4">
                            {expenses.map((x) => (
                                <Bar
                                    key={x.category + x.currency}
                                    name={label(x.category)}
                                    value={formatMoney(
                                        Number(x.total),
                                        x.currency,
                                    )}
                                    share={
                                        Number(x.total) / largest[x.currency]
                                    }
                                />
                            ))}
                        </div>
                    </Panel>
                )}
                {projects.length > 0 && (
                    <Panel title={t('Project progress today')} icon="Kanban">
                        <div className="space-y-4">
                            {projects.map((p) => (
                                <Bar
                                    key={p.id}
                                    name={p.name}
                                    value={t(':done of :all tasks done', {
                                        done: p.done_count,
                                        all: p.tasks_count,
                                    })}
                                    share={
                                        p.tasks_count
                                            ? p.done_count / p.tasks_count
                                            : 0
                                    }
                                />
                            ))}
                        </div>
                    </Panel>
                )}
            </div>
        </>
    );
}

function Bar({
    name,
    value,
    share,
}: {
    name: string;
    value: string;
    share: number;
}) {
    return (
        <div>
            <p className="flex justify-between gap-3">
                <span>{name}</span>
                <span className="font-medium tabular-nums">{value}</span>
            </p>
            <div className="mt-1.5 h-2 rounded-full bg-(--o-tint)">
                <div
                    className="h-full rounded-full bg-(--o-primary)"
                    style={{ width: `${Math.min(100, share * 100)}%` }}
                />
            </div>
        </div>
    );
}
