import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { named } from '@/components/office/finance';
import { FormFields } from '@/components/office/form';
import { LineItems, Totals, emptyLine, toLine } from '@/components/office/line-items';
import type { LineItem, Price } from '@/components/office/line-items';
import { PageHeader } from '@/components/office/ui';
import { isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Props = {
    plan: {
        id: number;
        title: string;
        client_id: number;
        project_id: number | null;
        repeats: string;
        next_on: string;
        ends_on: string | null;
        due_days: number;
        email: boolean;
        currency: string;
        discount_basis_points: number;
        tax_basis_points: number;
        notes: string | null;
        items: { description: string; quantity: number; unit_price: number }[];
    } | null;
    /** The contract that this plan is made for. */
    contract: { id: number; number: string; title: string; client_id: number; project_id: number | null; currency: string; value: number; starts_on: string; ends_on: string | null } | null;
    clients: (Option & { email: string | null })[];
    projects: (Option & { client_id: number | null })[];
    currencies: string[];
    repeats: string[];
    prices: Price[];
};

export default function RecurringForm({ plan, contract, clients, projects, currencies, repeats, prices }: Props) {
    const form = useForm<{
        contract_id: number | null;
        title: string;
        client_id: string;
        project_id: string;
        repeats: string;
        next_on: string;
        ends_on: string;
        due_days: string;
        email: boolean;
        currency: string;
        discount_percent: string;
        tax_percent: string;
        notes: string;
        items: LineItem[];
    }>({
        contract_id: contract?.id ?? null,
        title: plan?.title ?? contract?.title ?? '',
        client_id: String(plan?.client_id ?? contract?.client_id ?? clients[0]?.id ?? ''),
        project_id: String(plan?.project_id ?? contract?.project_id ?? ''),
        repeats: plan?.repeats ?? repeats[0],
        next_on: plan?.next_on ?? contract?.starts_on ?? isoDate(1),
        ends_on: plan?.ends_on ?? contract?.ends_on ?? '',
        due_days: String(plan?.due_days ?? 30),
        email: plan?.email ?? false,
        currency: plan?.currency ?? contract?.currency ?? currencies[0],
        discount_percent: String((plan?.discount_basis_points ?? 0) / 100),
        tax_percent: String((plan?.tax_basis_points ?? 0) / 100),
        notes: plan?.notes ?? '',
        items: plan?.items.map((i) => toLine(i, plan.currency)) ?? [contract ? toLine({ description: contract.title, quantity: 1, unit_price: contract.value }, contract.currency) : emptyLine()],
    });
    const { items, ...rest } = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const client = clients.find((c) => String(c.id) === form.data.client_id);
    const set = (name: string, value: unknown) => form.setData((d) => ({ ...d, [name]: value, ...(name === 'client_id' ? { project_id: '' } : {}) }));
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (plan) {
            form.put(`/office/recurring-invoices/${plan.id}`);
        } else {
            form.post('/office/recurring-invoices');
        }
    };

    return (
        <>
            <PageHeader title={plan ? t('Edit plan') : t('New plan')} subtitle={contract ? t('For the contract :number', { number: contract.number }) : t('The invoice is made on each date by itself')} icon="ArrowClockwise" back="/office/recurring-invoices" />
            <form onSubmit={submit} className="card grid max-w-4xl gap-6">
                <FormFields
                    fields={[
                        { name: 'title', label: 'Name of the plan', required: true, placeholder: 'Hosting and support' },
                        { name: 'client_id', label: 'Client', type: 'select', options: clients, required: true, half: true },
                        { name: 'project_id', label: 'Project', type: 'select', options: projects.filter((p) => String(p.client_id) === form.data.client_id), none: 'No project', half: true },
                        { name: 'repeats', label: 'How often', type: 'select', options: named(repeats), half: true },
                        { name: 'next_on', label: 'Next invoice on', type: 'date', required: true, half: true, min: isoDate() },
                        { name: 'ends_on', label: 'Last day of the plan', type: 'date', half: true, min: form.data.next_on, hint: 'Leave empty if it goes on.' },
                        { name: 'due_days', label: 'Days to pay', type: 'number', min: '0', max: '365', required: true, half: true },
                        { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
                        { name: 'discount_percent', label: 'Discount (%)', type: 'number', step: '0.01', min: '0', max: '100', half: true },
                        { name: 'tax_percent', label: 'Tax (%)', type: 'number', step: '0.01', min: '0', max: '100', required: true, half: true },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                <LineItems items={items} currency={form.data.currency} errors={errors} prices={prices} onChange={(x) => form.setData('items', x)} />
                <Totals items={items} currency={form.data.currency} discount={form.data.discount_percent} tax={form.data.tax_percent} />
                <FormFields
                    fields={[
                        { name: 'email', label: 'Email each invoice to the client by itself', type: 'checkbox', hint: client?.email ? `To ${client.email}. Otherwise it waits as a draft.` : 'This client has no email address, so the invoices wait as drafts.' },
                        { name: 'notes', label: 'Notes', type: 'textarea', rows: 3, hint: 'Printed on every invoice.' },
                    ]}
                    data={rest}
                    errors={errors}
                    onChange={set}
                />
                <button type="submit" disabled={form.processing} className="btn-primary justify-self-end">
                    {t('Save plan')}
                </button>
            </form>
        </>
    );
}
