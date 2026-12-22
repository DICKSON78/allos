import { ActivityList } from '@/components/office/activity-list';
import { Link, usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { money, percent, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    Empty,
    PageHeader,
    Panel,
    Status,
} from '@/components/office/ui';
import { formatDate, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type {
    OfficeActivity,
    Option,
    PayComponent,
    Person,
} from '@/types/office';

type Profile = {
    pay_grade_id: number | null;
    contract_type: string;
    contract_starts_on: string;
    contract_ends_on: string | null;
    tax_status: string;
    nssf: boolean;
    heslb: boolean;
    active: boolean;
    payment_method: string;
    details: Record<string, string | null> | null;
    grade:
        | (Option & {
              components: (PayComponent & {
                  pivot: { value: number | null };
              })[];
          })
        | null;
};

type Own = {
    id: number;
    pay_component_id: number;
    value: number | null;
    starts_on: string;
    ends_on: string | null;
    component: PayComponent;
};

type Props = {
    employee: Person & {
        email: string;
        job_title: string | null;
        department: string | null;
        started_on: string | null;
    };
    profile: Profile | null;
    activities: OfficeActivity[];
    salaries: {
        id: number;
        basic_salary: number;
        effective_on: string;
        reason: string;
        status: string;
        proposer: Person;
        decider: Person | null;
    }[];
    currentSalary: number | null;
    components: Own[];
    allComponents: PayComponent[];
    loans: {
        id: number;
        kind: string;
        amount: number;
        installment: number;
        reason: string;
        status: string;
        balance: number;
    }[];
    payslips: {
        id: number;
        gross: number;
        net: number;
        run: { month: string; status: string };
    }[];
    grades: Option[];
    options: { contracts: string[]; tax: string[]; methods: string[] };
};

const options = (values: string[]) =>
    values.map((v) => ({ id: v, name: label(v) }));

/** Shillings or a percentage, as it is typed in a form. */
export const typed = (c: PayComponent, value: number) =>
    c.calculation === 'percent' ? String(value / 100) : String(value);

export const shownValue = (c: PayComponent, value: number | null) => {
    const v = value ?? c.value;

    return c.calculation === 'percent'
        ? t(':percent of basic', { percent: percent(v) })
        : tzs(v);
};

export default function PayEmployee(props: Props) {
    const { employee, profile, currentSalary } = props;
    const { user, can } = usePage().props.auth;
    // Nobody changes their own pay. The server checks this too.
    const edit = can.includes('payroll.manage') && user.id !== employee.id;
    const url = `/office/payroll/employees/${employee.id}`;
    const own = new Set(props.components.map((c) => c.pay_component_id));

    const text = (name: string, title: string): FieldDef => ({
        name,
        label: title,
        half: true,
    });
    const profileFields: FieldDef[] = [
        {
            name: 'contract_type',
            label: 'Contract',
            type: 'select',
            half: true,
            options: options(props.options.contracts),
        },
        {
            name: 'pay_grade_id',
            label: 'Salary grade',
            type: 'select',
            half: true,
            options: props.grades,
            none: 'No grade',
        },
        {
            name: 'contract_starts_on',
            label: 'Contract starts',
            type: 'date',
            required: true,
            half: true,
        },
        {
            name: 'contract_ends_on',
            label: 'Contract ends',
            type: 'date',
            half: true,
            hint: 'Needed for a fixed-term contract, and when somebody leaves.',
        },
        {
            name: 'tax_status',
            label: 'Tax',
            type: 'select',
            half: true,
            options: [
                { id: 'resident', name: t('Resident, normal PAYE') },
                { id: 'non_resident', name: t('Non-resident') },
                { id: 'secondary', name: t('Second job') },
            ],
        },
        text('tin', 'TIN'),
        { ...text('nssf', 'Pays NSSF'), type: 'checkbox' },
        { ...text('heslb', 'Repays a HESLB loan'), type: 'checkbox' },
        text('nssf_number', 'NSSF number'),
        text('heslb_number', 'HESLB number'),
        text('national_id', 'National ID (NIDA)'),
        {
            name: 'payment_method',
            label: 'Paid by',
            type: 'select',
            half: true,
            options: options(props.options.methods),
        },
        text('bank_name', 'Bank'),
        text('bank_branch', 'Branch'),
        text('account_name', 'Account name'),
        text('account_number', 'Account number'),
        text('mobile_number', 'Mobile money number'),
        {
            name: 'active',
            label: 'Include in the payroll',
            type: 'checkbox',
        },
    ];
    const componentFields: FieldDef[] = [
        {
            name: 'pay_component_id',
            label: 'Allowance or deduction',
            type: 'select',
            options: props.allComponents.map((c) => ({
                id: c.id,
                name: `${c.name} (${shownValue(c, null)})`,
            })),
        },
        {
            name: 'value',
            label: 'Own amount or percentage',
            hint: 'Leave empty for the usual amount.',
        },
        {
            name: 'starts_on',
            label: 'From',
            type: 'date',
            required: true,
            half: true,
        },
        { name: 'ends_on', label: 'Until', type: 'date', half: true },
    ];

    return (
        <>
            <PageHeader
                title={employee.name}
                subtitle={[employee.job_title, employee.department]
                    .filter(Boolean)
                    .join(' · ')}
                icon="IdentificationCard"
                back="/office/payroll/employees"
                badge={
                    profile && (
                        <span
                            className={`badge badge-${profile.active ? 'success' : 'gray'}`}
                        >
                            {t(profile.active ? 'On the payroll' : 'Paused')}
                        </span>
                    )
                }
            >
                {edit && (
                    <FormDialog
                        trigger={t(
                            profile ? 'Edit pay details' : 'Add pay details',
                        )}
                        icon="PencilSimple"
                        variant={profile ? 'outline' : 'primary'}
                        wide
                        title={t('Pay details of :name', {
                            name: employee.name,
                        })}
                        fields={profileFields}
                        initial={
                            profile
                                ? {
                                      ...profile,
                                      grade: null,
                                      ...profile.details,
                                      details: null,
                                  }
                                : {
                                      nssf: true,
                                      active: true,
                                      contract_starts_on:
                                          employee.started_on ?? isoDate(),
                                  }
                        }
                        action={url}
                        method="put"
                    />
                )}
                {edit && profile && (
                    <FormDialog
                        trigger={t('New salary')}
                        icon="ChartLineUp"
                        title={t('New salary')}
                        subtitle={t(
                            'It applies from the month you choose, after somebody else approves it.',
                        )}
                        fields={[
                            {
                                name: 'basic_salary',
                                label: 'Basic salary per month (TZS)',
                                required: true,
                                half: true,
                                placeholder: '1,000,000',
                            },
                            {
                                name: 'month',
                                label: 'From month',
                                type: 'month',
                                required: true,
                                half: true,
                            },
                            {
                                name: 'reason',
                                label: 'Reason',
                                required: true,
                                placeholder: 'Contract, promotion, review…',
                            },
                        ]}
                        initial={{ month: isoDate().slice(0, 7) }}
                        action={`${url}/salaries`}
                        submit="Send for approval"
                    />
                )}
            </PageHeader>
            {!profile ? (
                <Empty
                    icon="IdentificationCard"
                    message={t(
                        'There are no pay details yet, so this employee gets no payslip.',
                    )}
                />
            ) : (
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <Panel title={t('Contract')} icon="IdentificationCard">
                        <p className="text-3xl font-bold tabular-nums">
                            {currentSalary === null
                                ? t('No salary yet')
                                : tzs(currentSalary)}
                        </p>
                        <p className="mb-4 text-(--o-muted)">
                            {t('Basic salary per month')}
                        </p>
                        <dl className="grid grid-cols-2 gap-3">
                            {(
                                [
                                    ['Contract', label(profile.contract_type)],
                                    ['Grade', profile.grade?.name],
                                    [
                                        'Starts',
                                        formatDate(profile.contract_starts_on),
                                    ],
                                    [
                                        'Ends',
                                        formatDate(profile.contract_ends_on),
                                    ],
                                    ['Tax', label(profile.tax_status)],
                                    ['NSSF', profile.nssf ? t('Yes') : t('No')],
                                    [
                                        'HESLB',
                                        profile.heslb ? t('Yes') : t('No'),
                                    ],
                                    ['Paid by', label(profile.payment_method)],
                                    ...Object.entries(
                                        profile.details ?? {},
                                    )
                                        .filter(([, v]) => v)
                                        .map(([k, v]) => [label(k), v]),
                                ] as [string, string | null][]
                            ).map(([k, v]) => (
                                <div key={k}>
                                    <dt className="text-xs text-(--o-muted)">
                                        {t(k)}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        {v || '–'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel
                        title={t('Allowances and deductions')}
                        icon="Coins"
                        actions={
                            edit &&
                            props.allComponents.length > 0 && (
                                <FormDialog
                                    trigger={t('Add')}
                                    icon="Plus"
                                    small
                                    title={t('Allowance or deduction')}
                                    fields={componentFields}
                                    initial={{
                                        starts_on: `${isoDate().slice(0, 7)}-01`,
                                    }}
                                    action={`${url}/components`}
                                />
                            )
                        }
                    >
                        <ul className="divide-y divide-(--o-border)">
                            {profile.grade?.components
                                .filter((c) => !own.has(c.id))
                                .map((c) => (
                                    <li
                                        key={`g${c.id}`}
                                        className="flex items-center gap-3 py-2.5"
                                    >
                                        <span className="flex-1">
                                            <span className="font-medium">
                                                {c.name}
                                            </span>
                                            <span className="block text-xs text-(--o-muted)">
                                                {t('From grade :grade', {
                                                    grade: profile.grade!.name,
                                                })}
                                            </span>
                                        </span>
                                        {c.kind === 'deduction' && '− '}
                                        {shownValue(c, c.pivot.value)}
                                    </li>
                                ))}
                            {props.components.map((c) => (
                                <li
                                    key={c.id}
                                    className="flex flex-wrap items-center gap-2 py-2.5"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="font-medium">
                                            {c.component.name}
                                        </span>
                                        <span className="block text-xs text-(--o-muted)">
                                            {formatDate(c.starts_on)} –{' '}
                                            {c.ends_on
                                                ? formatDate(c.ends_on)
                                                : t('no end')}
                                        </span>
                                    </span>
                                    <span className="tabular-nums">
                                        {c.component.kind === 'deduction' &&
                                            '− '}
                                        {shownValue(c.component, c.value)}
                                    </span>
                                    {edit && (
                                        <>
                                            <FormDialog
                                                icon="PencilSimple"
                                                small
                                                variant="outline"
                                                triggerTitle={t('Edit')}
                                                title={c.component.name}
                                                fields={componentFields.filter(
                                                    (f) =>
                                                        f.name !==
                                                        'pay_component_id',
                                                )}
                                                extra={{
                                                    pay_component_id:
                                                        c.pay_component_id,
                                                }}
                                                initial={{
                                                    value:
                                                        c.value === null
                                                            ? ''
                                                            : typed(
                                                                  c.component,
                                                                  c.value,
                                                              ),
                                                    starts_on: c.starts_on,
                                                    ends_on: c.ends_on,
                                                }}
                                                action={`${url}/components/${c.id}`}
                                                method="put"
                                            />
                                            <ActionButton
                                                href={`${url}/components/${c.id}`}
                                                method="delete"
                                                icon="Trash"
                                                title={t('Remove')}
                                                confirm={t(
                                                    'Remove this from the employee? Old payslips stay as they are.',
                                                )}
                                            />
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {!props.components.length &&
                            !profile.grade?.components.length && (
                                <p className="text-(--o-muted)">
                                    {t(
                                        'None. Set them up under Grades and components.',
                                    )}
                                </p>
                            )}
                    </Panel>
                </div>
            )}
            <h2 className="mt-6 mb-3 text-base font-semibold">
                {t('Salary history')}
            </h2>
            <DataTable
                rows={props.salaries}
                icon="ChartLineUp"
                empty={t('No salary has been set.')}
                columns={[
                    {
                        label: 'From',
                        cell: (s) => formatMonth(s.effective_on),
                    },
                    {
                        label: 'Basic salary',
                        className: money,
                        cell: (s) => tzs(s.basic_salary),
                    },
                    {
                        label: 'Reason',
                        cell: (s) => (
                            <>
                                {s.reason}
                                <p className="text-xs text-(--o-muted)">
                                    {t('Proposed by :name', {
                                        name: s.proposer.name,
                                    })}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (s) => (
                            <>
                                <Status value={s.status} />
                                {s.decider && (
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {s.decider.name}
                                    </p>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (s) =>
                            edit &&
                            s.status === 'pending' && (
                                <ActionButton
                                    href={`/office/payroll/salaries/${s.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove proposal')}
                                    confirm={t('Remove this proposal?')}
                                />
                            ),
                    },
                ]}
            />
            <div className="mt-5 grid items-start gap-5 xl:grid-cols-3">
                <Panel title={t('Payslips')} icon="FileText">
                    <ul className="divide-y divide-(--o-border)">
                        {props.payslips.map((p) => (
                            <li key={p.id} className="flex gap-3 py-2.5">
                                <Link
                                    href={`/office/payroll/payslips/${p.id}`}
                                    className="flex-1 text-(--o-primary-dark) hover:underline"
                                >
                                    {formatMonth(p.run.month)}
                                </Link>
                                <span className="tabular-nums">
                                    {tzs(p.net)}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {!props.payslips.length && (
                        <p className="text-(--o-muted)">{t('None yet.')}</p>
                    )}
                </Panel>
                <Panel title={t('Loans')} icon="Bank">
                    <ul className="divide-y divide-(--o-border)">
                        {props.loans.map((l) => (
                            <li
                                key={l.id}
                                className="flex items-center gap-3 py-2.5"
                            >
                                <span className="flex-1">
                                    {l.reason}
                                    <span className="block text-xs text-(--o-muted)">
                                        {t(':left left of :amount', {
                                            left: tzs(l.balance),
                                            amount: tzs(l.amount),
                                        })}
                                    </span>
                                </span>
                                <Status value={l.status} />
                            </li>
                        ))}
                    </ul>
                    {!props.loans.length && (
                        <p className="text-(--o-muted)">{t('None.')}</p>
                    )}
                </Panel>
                <Panel title={t('Changes')} icon="Clock">
                    <ActivityList items={props.activities} />
                    {!props.activities.length && (
                        <p className="text-(--o-muted)">{t('None yet.')}</p>
                    )}
                </Panel>
            </div>
        </>
    );
}
