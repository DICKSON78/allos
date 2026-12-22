import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormFields } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { PayrollNav } from '@/components/office/payroll-nav';
import { PageHeader, Panel } from '@/components/office/ui';
import { t } from '@/lib/i18n';

type Band = { over: number | string; rate: number | string };
type Rates = Record<string, number | string> & { paye_bands: Band[] };

const percents: [string, string][] = [
    ['nssf_employee', 'NSSF, employee (%)'],
    ['nssf_employer', 'NSSF, company (%)'],
    ['wcf', 'WCF, company (%)'],
    ['sdl', 'SDL, company (%)'],
    ['heslb', 'HESLB, employee (%)'],
    ['non_resident', 'PAYE for non-residents (%)'],
    ['secondary', 'PAYE for a second job (%)'],
];
const factors: [string, string][] = [
    ['overtime_normal', 'Normal overtime (times the hourly pay)'],
    ['overtime_rest_day', 'Rest day or holiday (times)'],
    ['overtime_night', 'Night overtime (times)'],
];

export default function RatesPage({ rates }: { rates: Rates }) {
    const edit = usePage().props.auth.can.includes('payroll.manage');
    const form = useForm<Record<string, any>>({
        ...rates,
        ...Object.fromEntries(
            percents.map(([k]) => [k, String(Number(rates[k]) / 100)]),
        ),
        ...Object.fromEntries(
            factors.map(([k]) => [k, String(Number(rates[k]) / 10000)]),
        ),
        paye_bands: rates.paye_bands.map((b) => ({
            over: String(b.over),
            rate: String(Number(b.rate) / 100),
        })),
    });
    const bands = form.data.paye_bands as Band[];
    const setBand = (i: number, change: Partial<Band>) =>
        form.setData(
            'paye_bands',
            bands.map((b, n) => (n === i ? { ...b, ...change } : b)),
        );
    const errors = form.errors as Partial<Record<string, string>>;
    const bandError = Object.entries(errors).find(([k]) =>
        k.startsWith('paye_bands'),
    )?.[1];
    const number = ([name, title]: [string, string]): FieldDef => ({
        name,
        label: title,
        type: 'number',
        step: '0.001',
        min: '0',
        required: true,
        half: true,
    });
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/office/payroll/rates', { preserveScroll: true });
    };
    const fields = (list: FieldDef[]) => (
        <FormFields
            fields={list}
            data={form.data}
            errors={errors}
            onChange={(name, value) => form.setData(name, value)}
        />
    );

    return (
        <>
            <PageHeader
                title={t('Tax and rates')}
                subtitle={t(
                    'Used for every new calculation. Approved payrolls keep the rates they were made with.',
                )}
                icon="SlidersHorizontal"
            />
            <PayrollNav />
            <form onSubmit={save}>
                <fieldset
                    disabled={!edit}
                    className="grid items-start gap-5 xl:grid-cols-2"
                >
                    <Panel title={t('PAYE bands per month')} icon="Receipt">
                        <div className="space-y-2">
                            <div className="grid grid-cols-[1fr_7rem_2.5rem] gap-2 text-xs font-medium text-(--o-muted)">
                                <span>{t('Taxable pay over (TZS)')}</span>
                                <span>{t('Rate in %')}</span>
                            </div>
                            {bands.map((b, i) => (
                                <div
                                    key={i}
                                    className="grid grid-cols-[1fr_7rem_2.5rem] items-center gap-2"
                                >
                                    <input
                                        type="number"
                                        min="0"
                                        required
                                        className="form-input"
                                        aria-label={`${t('Taxable pay over (TZS)')} ${i + 1}`}
                                        value={b.over}
                                        onChange={(e) =>
                                            setBand(i, { over: e.target.value })
                                        }
                                    />
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        required
                                        className="form-input"
                                        aria-label={`${t('Rate in %')} ${i + 1}`}
                                        value={b.rate}
                                        onChange={(e) =>
                                            setBand(i, { rate: e.target.value })
                                        }
                                    />
                                    {i > 0 && edit && (
                                        <button
                                            type="button"
                                            className="btn-outline btn-xs"
                                            aria-label={t('Remove band')}
                                            onClick={() =>
                                                form.setData(
                                                    'paye_bands',
                                                    bands.filter(
                                                        (_, n) => n !== i,
                                                    ),
                                                )
                                            }
                                        >
                                            <Icon name="X" size={14} />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                        {bandError && (
                            <p
                                role="alert"
                                className="mt-2 text-xs text-(--o-danger)"
                            >
                                {bandError}
                            </p>
                        )}
                        {edit && (
                            <button
                                type="button"
                                className="btn-outline btn-xs mt-3"
                                onClick={() =>
                                    form.setData('paye_bands', [
                                        ...bands,
                                        { over: '', rate: '' },
                                    ])
                                }
                            >
                                <Icon name="Plus" size={14} />
                                {t('Add band')}
                            </button>
                        )}
                        <p className="form-hint mt-3">
                            {t(
                                'The rate applies only to the part of the pay inside the band.',
                            )}
                        </p>
                    </Panel>
                    <Panel title={t('Contributions')} icon="Bank">
                        {fields([
                            ...percents.map(number),
                            {
                                name: 'heslb_base',
                                label: 'HESLB is taken from',
                                type: 'select',
                                half: true,
                                options: [
                                    { id: 'basic', name: t('Basic salary') },
                                    { id: 'gross', name: t('Gross pay') },
                                ],
                            },
                            {
                                ...number([
                                    'sdl_min_employees',
                                    'SDL starts at (employees)',
                                ]),
                                step: '1',
                            },
                        ])}
                    </Panel>
                    <Panel title={t('Overtime')} icon="Timer">
                        {fields([
                            ...factors.map(number),
                            {
                                ...number([
                                    'hours_per_month',
                                    'Working hours in a month',
                                ]),
                                step: '1',
                            },
                        ])}
                        <p className="form-hint mt-3">
                            {t(
                                'The hourly pay is the basic salary divided by the working hours in a month.',
                            )}
                        </p>
                    </Panel>
                </fieldset>
                {edit && (
                    <div className="mt-5">
                        <button
                            type="submit"
                            className="btn-primary"
                            disabled={form.processing}
                        >
                            {t('Save')}
                        </button>
                    </div>
                )}
            </form>
        </>
    );
}
