import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog, FormFields } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { LineItems, emptyLine } from '@/components/office/line-items';
import type { LineItem } from '@/components/office/line-items';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    Modal,
    PageHeader,
    Pagination,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, Option, Paginated, Person } from '@/types/office';

type Supplier = Option & {
    id: number;
    email?: string | null;
    phone?: string | null;
    address?: string | null;
    tax_id?: string | null;
};

type Props = {
    purchases: Paginated<{
        id: number;
        user_id: number;
        user: Person;
        supplier: Option | null;
        title: string;
        justification: string | null;
        total: number;
        currency: string;
        status: string;
        created_at: string;
        items: {
            id: number;
            description: string;
            quantity: number;
            unit_price: number;
        }[];
        approvals: Approval[];
    }>;
    suppliers: Supplier[];
    currencies: string[];
};

const supplierFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'address', label: 'Address' },
    { name: 'tax_id', label: 'TIN' },
];

export default function Purchases({ purchases, suppliers, currencies }: Props) {
    const { user, can } = usePage().props.auth;
    const finance = can.includes('finance.manage');
    const [open, setOpen] = useState(false);
    const [view, setView] = useState<'requests' | 'suppliers'>('requests');

    return (
        <>
            <PageHeader
                title={t('Purchases')}
                subtitle={t('Ask for something the office should buy')}
                icon="ShoppingCart"
            >
                {finance && view === 'suppliers' && (
                    <FormDialog
                        trigger={t('Add supplier')}
                        icon="Plus"
                        variant="outline"
                        title={t('Add supplier')}
                        fields={supplierFields}
                        action="/office/suppliers"
                    />
                )}
                <button
                    type="button"
                    className="btn-primary"
                    onClick={() => setOpen(true)}
                >
                    <Icon name="Plus" size={16} /> {t('New request')}
                </button>
            </PageHeader>
            {finance && (
                <Tabs
                    name={t('Purchases')}
                    className="mb-5"
                    active={view}
                    onChange={setView}
                    items={[
                        {
                            key: 'requests',
                            label: 'Requests',
                            icon: 'ShoppingCart',
                        },
                        {
                            key: 'suppliers',
                            label: 'Suppliers',
                            icon: 'Storefront',
                        },
                    ]}
                />
            )}
            {view === 'requests' ? (
                <>
                    <DataTable
                        rows={purchases.data}
                        empty={t('No purchase requests yet.')}
                        icon="ShoppingCart"
                        columns={[
                            {
                                label: 'Request',
                                cell: (p) => (
                                    <details>
                                        <summary className="cursor-pointer font-medium">
                                            {p.title}
                                        </summary>
                                        {p.justification && (
                                            <p className="mt-1 max-w-sm whitespace-pre-line text-(--o-muted)">
                                                {p.justification}
                                            </p>
                                        )}
                                        <ul className="mt-2 space-y-1 text-xs">
                                            {p.items.map((i) => (
                                                <li key={i.id}>
                                                    {i.quantity} ×{' '}
                                                    {i.description},{' '}
                                                    {formatMoney(
                                                        i.unit_price,
                                                        p.currency,
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </details>
                                ),
                            },
                            {
                                label: 'Requested by',
                                cell: (p) => (
                                    <>
                                        {p.user.name}
                                        <p className="text-xs text-(--o-muted)">
                                            {formatDate(p.created_at)}
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: 'Supplier',
                                cell: (p) => p.supplier?.name ?? '–',
                            },
                            {
                                label: 'Total',
                                className:
                                    'text-right tabular-nums whitespace-nowrap',
                                cell: (p) => formatMoney(p.total, p.currency),
                            },
                            {
                                label: 'Status',
                                cell: (p) => (
                                    <>
                                        <Status value={p.status} />
                                        <Decision approvals={p.approvals} />
                                    </>
                                ),
                            },
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (p) => (
                                    <>
                                        {p.status === 'pending' &&
                                            (p.user_id === user.id ? (
                                                <ActionButton
                                                    href={`/office/purchases/${p.id}/cancel`}
                                                    icon="X"
                                                >
                                                    {t('Cancel')}
                                                </ActionButton>
                                            ) : (
                                                can.includes(
                                                    'spending.approve',
                                                ) && (
                                                    <DecideButtons
                                                        href={`/office/purchases/${p.id}/decide`}
                                                    />
                                                )
                                            ))}
                                        {finance &&
                                            (p.status === 'approved' ||
                                                p.status === 'ordered') && (
                                                <ActionButton
                                                    href={`/office/purchases/${p.id}/advance`}
                                                    icon="Package"
                                                    variant="primary"
                                                >
                                                    {t(
                                                        p.status === 'approved'
                                                            ? 'Mark as ordered'
                                                            : 'Mark as received',
                                                    )}
                                                </ActionButton>
                                            )}
                                    </>
                                ),
                            },
                        ]}
                    />
                    <Pagination page={purchases} />
                </>
            ) : (
                <DataTable
                    rows={suppliers}
                    empty={t('No suppliers yet.')}
                    icon="Storefront"
                    columns={[
                        {
                            label: 'Name',
                            cell: (s) => (
                                <span className="font-medium">{s.name}</span>
                            ),
                        },
                        { label: 'Email', cell: (s) => s.email ?? '–' },
                        { label: 'Phone', cell: (s) => s.phone ?? '–' },
                        { label: 'TIN', cell: (s) => s.tax_id ?? '–' },
                        {
                            label: 'Actions',
                            className: 'text-right',
                            cell: (s) => (
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit supplier')}
                                    fields={supplierFields}
                                    initial={{
                                        name: s.name,
                                        email: s.email ?? null,
                                        phone: s.phone ?? null,
                                        address: s.address ?? null,
                                        tax_id: s.tax_id ?? null,
                                    }}
                                    action={`/office/suppliers/${s.id}`}
                                    method="put"
                                />
                            ),
                        },
                    ]}
                />
            )}
            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title={t('New purchase request')}
                wide
            >
                <PurchaseForm
                    suppliers={suppliers}
                    currencies={currencies}
                    onDone={() => setOpen(false)}
                />
            </Modal>
        </>
    );
}

function PurchaseForm({
    suppliers,
    currencies,
    onDone,
}: {
    suppliers: Supplier[];
    currencies: string[];
    onDone: () => void;
}) {
    const form = useForm<{
        title: string;
        justification: string;
        supplier_id: string;
        currency: string;
        items: LineItem[];
    }>({
        title: '',
        justification: '',
        supplier_id: '',
        currency: currencies[0],
        items: [emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/office/purchases', {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-5">
            <FormFields
                fields={[
                    { name: 'title', label: 'What is needed', required: true },
                    {
                        name: 'supplier_id',
                        label: 'Supplier',
                        type: 'select',
                        options: suppliers,
                        none: 'Not chosen yet',
                        half: true,
                    },
                    {
                        name: 'currency',
                        label: 'Currency',
                        type: 'select',
                        options: currencies.map((c) => ({ id: c, name: c })),
                        half: true,
                    },
                    {
                        name: 'justification',
                        label: 'Why is it needed?',
                        type: 'textarea',
                        rows: 2,
                    },
                ]}
                data={rest}
                errors={errors}
                onChange={(name, value) =>
                    form.setData((d) => ({ ...d, [name]: value }))
                }
            />
            <LineItems
                items={items}
                currency={form.data.currency}
                errors={errors}
                onChange={(x) => form.setData('items', x)}
            />
            <button
                type="submit"
                className="btn-primary justify-self-end"
                disabled={form.processing}
            >
                {t('Send for approval')}
            </button>
        </form>
    );
}
