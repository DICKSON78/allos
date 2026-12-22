import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { PayrollNav, money, tzs } from '@/components/office/payroll-nav';
import { Avatar, DataTable, PageHeader, Tabs } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Row = {
    id: number;
    name: string;
    job_title: string | null;
    department: string | null;
    salary: number | null;
    profile: {
        contract_type: string;
        active: boolean;
        contract_ends_on: string | null;
        grade: string | null;
        incomplete: boolean;
    } | null;
};

/** What still keeps somebody from being paid correctly. */
function problem(r: Row): string | null {
    if (!r.profile) {
        return 'No pay details';
    }

    if (!r.profile.active) {
        return null;
    }

    if (r.salary === null) {
        return 'No approved salary';
    }

    return r.profile.incomplete ? 'No account number' : null;
}

export default function PayEmployees({ employees }: { employees: Row[] }) {
    const canImport =
        usePage().props.auth.can.includes('payroll.manage');
    const [filter, setFilter] = useState<'all' | 'todo'>('all');
    const [query, setQuery] = useState('');
    const rows = employees.filter(
        (r) =>
            (filter === 'all' || problem(r)) &&
            `${r.name} ${r.department ?? ''} ${r.profile?.grade ?? ''}`
                .toLowerCase()
                .includes(query.toLowerCase()),
    );

    return (
        <>
            <PageHeader
                title={t('Pay of employees')}
                subtitle={t('Contract, salary, allowances and payment details')}
                icon="UsersThree"
            >
                {canImport && (
                    <>
                        <a
                            href="/office/payroll/employees/import-template"
                            className="btn-outline"
                        >
                            <Icon name="DownloadSimple" size={16} />{' '}
                            {t('File to fill in')}
                        </a>
                        <FormDialog
                            trigger={t('Import')}
                            icon="UploadSimple"
                            title={t('Import pay details')}
                            subtitle={t(
                                'Upload the filled file as CSV. It replaces the pay details of the people in it. New salaries wait for approval by somebody else.',
                            )}
                            fields={[
                                {
                                    name: 'file',
                                    label: 'CSV file',
                                    type: 'file',
                                    required: true,
                                },
                            ]}
                            action="/office/payroll/employees/import"
                            submit="Import"
                        />
                    </>
                )}
            </PageHeader>
            <PayrollNav />
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <Tabs
                    name={t('Show')}
                    active={filter}
                    onChange={setFilter}
                    items={[
                        { key: 'all', label: 'Everyone' },
                        { key: 'todo', label: 'Something is missing' },
                    ]}
                />
                <input
                    type="search"
                    className="form-input max-w-64"
                    placeholder={t('Search')}
                    aria-label={t('Search employees')}
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            <DataTable
                rows={rows}
                icon="UsersThree"
                empty={t('Nobody here.')}
                columns={[
                    {
                        label: 'Employee',
                        cell: (r) => (
                            <Link
                                href={`/office/payroll/employees/${r.id}`}
                                className="flex items-center gap-3"
                            >
                                <Avatar name={r.name} />
                                <span>
                                    <span className="font-medium text-(--o-primary-dark)">
                                        {r.name}
                                    </span>
                                    <span className="block text-xs text-(--o-muted)">
                                        {[r.job_title, r.department]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                            </Link>
                        ),
                    },
                    {
                        label: 'Contract',
                        cell: (r) =>
                            r.profile ? (
                                <>
                                    {label(r.profile.contract_type)}
                                    {r.profile.contract_ends_on && (
                                        <p className="text-xs text-(--o-muted)">
                                            {t('until :date', {
                                                date: formatDate(
                                                    r.profile.contract_ends_on,
                                                ),
                                            })}
                                        </p>
                                    )}
                                </>
                            ) : (
                                '–'
                            ),
                    },
                    { label: 'Grade', cell: (r) => r.profile?.grade ?? '–' },
                    {
                        label: 'Basic salary',
                        className: money,
                        cell: (r) => (r.salary === null ? '–' : tzs(r.salary)),
                    },
                    {
                        label: 'Status',
                        cell: (r) => {
                            const missing = problem(r);

                            return missing ? (
                                <span className="badge badge-warning">
                                    {t(missing)}
                                </span>
                            ) : (
                                <span
                                    className={`badge badge-${r.profile?.active ? 'success' : 'gray'}`}
                                >
                                    {t(r.profile?.active ? 'Ready' : 'Paused')}
                                </span>
                            );
                        },
                    },
                ]}
            />
        </>
    );
}
