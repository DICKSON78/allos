import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    PageHeader,
    StatTile,
} from '@/components/office/ui';
import { t } from '@/lib/i18n';

type Row = {
    /** Department, or 0 for people without one. */
    id: number;
    name: string;
    budget_id: number | null;
    budget: number;
    expenses: number;
    purchases: number;
    bills: number;
};

export default function Budgets({ year, rows }: { year: number; rows: Row[] }) {
    const manage = usePage().props.auth.can.includes('finance.manage');
    const spent = (r: Row) => r.expenses + r.purchases + r.bills;
    const budget = rows.reduce((sum, r) => sum + r.budget, 0);
    const used = rows.reduce((sum, r) => sum + spent(r), 0);

    return (
        <>
            <PageHeader
                title={t('Budgets')}
                subtitle={t(
                    'What each department may spend and what is approved so far',
                )}
                icon="Coins"
            >
                <nav
                    className="flex items-center gap-2"
                    aria-label={t('Year')}
                >
                    <Link
                        href={`/office/budgets?year=${year - 1}`}
                        className="page-btn"
                        aria-label={String(year - 1)}
                    >
                        <Icon name="CaretLeft" />
                    </Link>
                    <strong>{year}</strong>
                    <Link
                        href={`/office/budgets?year=${year + 1}`}
                        className="page-btn"
                        aria-label={String(year + 1)}
                    >
                        <Icon name="CaretRight" />
                    </Link>
                </nav>
            </PageHeader>
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <StatTile name={t('Budget')} value={tzs(budget)} icon="Coins" />
                <StatTile name={t('Spent')} value={tzs(used)} icon="Receipt" />
                <StatTile
                    name={t('Left')}
                    value={tzs(budget - used)}
                    icon="Wallet"
                />
            </div>
            <DataTable
                rows={rows}
                icon="Coins"
                empty={t('Add departments under Employees first.')}
                columns={[
                    {
                        label: 'Department',
                        cell: (r) => (
                            <span className="font-medium">{r.name}</span>
                        ),
                    },
                    {
                        label: 'Budget',
                        className: money,
                        cell: (r) => (r.budget ? tzs(r.budget) : '–'),
                    },
                    {
                        label: 'Expenses',
                        className: money,
                        cell: (r) => tzs(r.expenses),
                    },
                    {
                        label: 'Purchases',
                        className: money,
                        cell: (r) => tzs(r.purchases),
                    },
                    {
                        label: 'Other bills',
                        className: money,
                        cell: (r) => tzs(r.bills),
                    },
                    {
                        label: 'Used',
                        cell: (r) => {
                            if (!r.budget) {
                                return (
                                    <span className="text-(--o-muted)">
                                        {t('No budget')}
                                    </span>
                                );
                            }

                            const share = Math.round(
                                (spent(r) / r.budget) * 100,
                            );

                            return (
                                <span className="flex items-center gap-2.5">
                                    <span className="h-2 w-28 overflow-hidden rounded-full bg-(--o-primary-light)">
                                        <span
                                            className={`block h-full rounded-full ${share > 100 ? 'bg-(--o-danger)' : 'bg-(--o-primary)'}`}
                                            style={{
                                                width: `${Math.min(share, 100)}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="tabular-nums">
                                        {share}%
                                    </span>
                                    {share > 100 && (
                                        <span className="badge badge-danger">
                                            {t('Over budget')}
                                        </span>
                                    )}
                                </span>
                            );
                        },
                    },
                    ...(manage
                        ? [
                              {
                                  label: 'Actions',
                                  className: 'text-right',
                                  cell: (r: Row) =>
                                      r.id > 0 && (
                                          <span className="inline-flex gap-1.5">
                                              <FormDialog
                                                  icon="PencilSimple"
                                                  small
                                                  variant="outline"
                                                  triggerTitle={t('Set budget')}
                                                  title={t(
                                                      'Budget of :name for :year',
                                                      { name: r.name, year },
                                                  )}
                                                  fields={[
                                                      {
                                                          name: 'amount',
                                                          label: 'Amount (TZS)',
                                                          required: true,
                                                          placeholder:
                                                              '20,000,000',
                                                      },
                                                  ]}
                                                  initial={{
                                                      amount: r.budget
                                                          ? String(r.budget)
                                                          : null,
                                                  }}
                                                  extra={{
                                                      department_id: r.id,
                                                      year,
                                                  }}
                                                  action="/office/budgets"
                                              />
                                              {r.budget_id && (
                                                  <ActionButton
                                                      href={`/office/budgets/${r.budget_id}`}
                                                      method="delete"
                                                      icon="Trash"
                                                      title={t('Delete')}
                                                      confirm={t(
                                                          'Remove this budget?',
                                                      )}
                                                  />
                                              )}
                                          </span>
                                      ),
                              },
                          ]
                        : []),
                ]}
            />
            <p className="mt-3 text-xs text-(--o-muted)">
                {t(
                    'Counts approved expenses and purchases in shillings, by the department of the person who asked.',
                )}
            </p>
        </>
    );
}
