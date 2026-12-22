import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, PageHeader, Status } from '@/components/office/ui';
import { currencyDecimals, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

type Price = { id: number; name: string; description: string | null; unit: string | null; unit_price: number; currency: string; active: boolean };

export default function Prices({ prices, currencies }: { prices: Price[]; currencies: string[] }) {
    const fields: FieldDef[] = [
        { name: 'name', label: 'Service or product', required: true },
        { name: 'description', label: 'Description', hint: 'Printed on quotations and invoices. Leave empty to use the name.' },
        { name: 'unit_price', label: 'Price', required: true, half: true },
        { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
        { name: 'unit', label: 'Per', placeholder: t('Month, user, project…') },
        { name: 'active', label: 'Can be chosen on new quotations', type: 'checkbox' },
    ];

    return (
        <>
            <PageHeader title={t('Price list')} subtitle={t('Usual prices, to fill in quotations and invoices quickly')} icon="Tag">
                <FormDialog trigger={t('Add price')} icon="Plus" title={t('Add price')} fields={fields} initial={{ active: true }} action="/office/price-list" />
            </PageHeader>
            <SalesNav />
            <DataTable
                rows={prices}
                empty={t('No prices yet. Add what Allos sells most often.')}
                icon="Tag"
                columns={[
                    {
                        label: 'Service or product',
                        cell: (p) => (
                            <span className="font-medium">
                                {p.name}
                                {p.description && <span className="block text-xs font-normal text-(--o-muted)">{p.description}</span>}
                            </span>
                        ),
                    },
                    {
                        label: 'Price',
                        className: 'text-right tabular-nums whitespace-nowrap',
                        cell: (p) => `${formatMoney(p.unit_price, p.currency)}${p.unit ? ` / ${p.unit}` : ''}`,
                    },
                    { label: 'Status', cell: (p) => <Status value={p.active ? 'active' : 'inactive'} /> },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit price')}
                                    fields={fields}
                                    initial={{ ...p, unit_price: String(p.unit_price / 10 ** currencyDecimals(p.currency)) }}
                                    action={`/office/price-list/${p.id}`}
                                    method="put"
                                />
                                <ActionButton href={`/office/price-list/${p.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove :name from the price list?', { name: p.name })} />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
