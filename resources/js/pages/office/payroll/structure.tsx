import { usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { PayrollNav, money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    Empty,
    PageHeader,
    Panel,
} from '@/components/office/ui';
import { t } from '@/lib/i18n';
import type { Option, PayComponent } from '@/types/office';
import { shownValue, typed } from './employee';

type Grade = Option & {
    description: string | null;
    min_salary: number;
    max_salary: number;
    profiles_count: number;
    components: (PayComponent & {
        id: number;
        pivot: { value: number | null };
    })[];
};

const gradeFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, placeholder: 'G5 Senior' },
    {
        name: 'min_salary',
        label: 'Lowest basic salary (TZS)',
        required: true,
        half: true,
    },
    {
        name: 'max_salary',
        label: 'Highest basic salary (TZS)',
        required: true,
        half: true,
    },
    { name: 'description', label: 'Description', type: 'textarea', rows: 2 },
];

const componentFields: FieldDef[] = [
    {
        name: 'name',
        label: 'Name on the payslip',
        required: true,
        placeholder: 'Housing allowance',
    },
    {
        name: 'kind',
        label: 'Type',
        type: 'select',
        half: true,
        options: [
            { id: 'allowance', name: t('Allowance (paid)') },
            { id: 'deduction', name: t('Deduction (taken)') },
        ],
    },
    {
        name: 'calculation',
        label: 'Calculated as',
        type: 'select',
        half: true,
        options: [
            { id: 'fixed', name: t('Fixed amount in TZS') },
            { id: 'percent', name: t('% of the basic salary') },
        ],
    },
    {
        name: 'value',
        label: 'Usual amount or percentage',
        required: true,
        hint: 'A grade or an employee can have a different one.',
    },
    { name: 'taxable', label: 'Allowance counts for PAYE', type: 'checkbox' },
    {
        name: 'pensionable',
        label: 'Allowance counts for NSSF',
        type: 'checkbox',
    },
    {
        name: 'before_tax',
        label: 'Deduction is taken before tax',
        type: 'checkbox',
    },
    { name: 'active', label: 'In use', type: 'checkbox' },
];

export default function Structure({
    grades,
    components,
}: {
    grades: Grade[];
    components: PayComponent[];
}) {
    const edit = usePage().props.auth.can.includes('payroll.manage');

    return (
        <>
            <PageHeader
                title={t('Grades and components')}
                subtitle={t(
                    'The salary structure: ranges per grade, and what comes on top',
                )}
                icon="Stack"
            >
                {edit && (
                    <>
                        <FormDialog
                            trigger={t('Allowance or deduction')}
                            icon="Plus"
                            variant="outline"
                            title={t('New allowance or deduction')}
                            fields={componentFields}
                            initial={{
                                taxable: true,
                                pensionable: true,
                                active: true,
                            }}
                            action="/office/payroll/components"
                        />
                        <FormDialog
                            trigger={t('Grade')}
                            icon="Plus"
                            title={t('New grade')}
                            fields={gradeFields}
                            action="/office/payroll/grades"
                        />
                    </>
                )}
            </PageHeader>
            <PayrollNav />
            {grades.length === 0 && (
                <Panel title={t('Grades')} icon="Stack" className="mb-5">
                    <Empty
                        icon="Stack"
                        message={t(
                            'No grades yet. They are optional, but keep salaries of the same level in one range.',
                        )}
                    />
                </Panel>
            )}
            <div className="mb-6 grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                {grades.map((g) => (
                    <Panel
                        key={g.id}
                        title={g.name}
                        icon="Stack"
                        actions={
                            edit && (
                                <span className="flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit grade')}
                                        fields={gradeFields}
                                        initial={{
                                            name: g.name,
                                            description: g.description,
                                            min_salary: g.min_salary,
                                            max_salary: g.max_salary,
                                        }}
                                        action={`/office/payroll/grades/${g.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/payroll/grades/${g.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Remove')}
                                        confirm={t('Remove this grade?')}
                                    />
                                </span>
                            )
                        }
                    >
                        <p className="font-semibold tabular-nums">
                            {tzs(g.min_salary)} – {tzs(g.max_salary)}
                        </p>
                        <p className="text-xs text-(--o-muted)">
                            {t('Employees: :n', { n: g.profiles_count })}
                        </p>
                        {g.description && (
                            <p className="mt-2 text-(--o-muted)">
                                {g.description}
                            </p>
                        )}
                        <ul className="mt-3 divide-y divide-(--o-border) border-t border-(--o-border)">
                            {g.components.map((c) => (
                                <li
                                    key={c.id}
                                    className="flex items-center gap-2 py-2"
                                >
                                    <span className="flex-1">{c.name}</span>
                                    <span className="tabular-nums">
                                        {c.kind === 'deduction' && '− '}
                                        {shownValue(c, c.pivot.value)}
                                    </span>
                                    {edit && (
                                        <ActionButton
                                            href={`/office/payroll/grades/${g.id}/components/${c.id}`}
                                            method="delete"
                                            icon="X"
                                            title={t('Take off this grade')}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                        {edit && components.length > 0 && (
                            <div className="mt-3">
                                <FormDialog
                                    trigger={t('Add or change')}
                                    icon="Plus"
                                    small
                                    variant="outline"
                                    title={t('What grade :grade gets', {
                                        grade: g.name,
                                    })}
                                    fields={[
                                        {
                                            name: 'pay_component_id',
                                            label: 'Allowance or deduction',
                                            type: 'select',
                                            options: components.map((c) => ({
                                                id: c.id,
                                                name: `${c.name} (${shownValue(c, null)})`,
                                            })),
                                        },
                                        {
                                            name: 'value',
                                            label: 'Amount or percentage for this grade',
                                            hint: 'Leave empty for the usual amount.',
                                        },
                                    ]}
                                    action={`/office/payroll/grades/${g.id}/components`}
                                />
                            </div>
                        )}
                    </Panel>
                ))}
            </div>
            <h2 className="mb-3 text-base font-semibold">
                {t('Allowances and deductions')}
            </h2>
            <DataTable
                rows={components}
                icon="Coins"
                empty={t('None yet. Add housing, transport, union fees and so on.')}
                columns={[
                    {
                        label: 'Name',
                        cell: (c) => (
                            <span className="font-medium">{c.name}</span>
                        ),
                    },
                    {
                        label: 'Type',
                        cell: (c) => (
                            <span
                                className={`badge badge-${c.kind === 'allowance' ? 'success' : 'warning'}`}
                            >
                                {t(
                                    c.kind === 'allowance'
                                        ? 'Allowance'
                                        : 'Deduction',
                                )}
                            </span>
                        ),
                    },
                    {
                        label: 'Usual amount',
                        className: money,
                        cell: (c) => shownValue(c, null),
                    },
                    {
                        label: 'Counts for',
                        cell: (c) =>
                            (c.kind === 'allowance'
                                ? [
                                      c.taxable && 'PAYE',
                                      c.pensionable && 'NSSF',
                                  ]
                                : [c.before_tax && t('Before tax')]
                            )
                                .filter(Boolean)
                                .join(', ') || '–',
                    },
                    {
                        label: 'In use',
                        cell: (c) => t(c.active ? 'Yes' : 'No'),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (c) =>
                            edit && (
                                <span className="inline-flex gap-1.5">
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={c.name}
                                        fields={componentFields}
                                        initial={{
                                            ...c,
                                            value: typed(c, c.value),
                                        }}
                                        action={`/office/payroll/components/${c.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`/office/payroll/components/${c.id}`}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Remove')}
                                        confirm={t('Remove this?')}
                                    />
                                </span>
                            ),
                    },
                ]}
            />
        </>
    );
}
