import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { named } from '@/components/office/finance';
import { FormFields } from '@/components/office/form';
import type { FieldDef, FormValues } from '@/components/office/form';
import { PageHeader } from '@/components/office/ui';
import { currencyDecimals, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Template = { id: number; name: string; type: string; body: string; reviewed: boolean };
type Values = {
    client_id: number | null;
    project_id: number | null;
    quotation_id: number | null;
    owner_id: number | null;
    type: string;
    title: string;
    body: string | null;
    on_paper: boolean;
    currency: string;
    value: number;
    starts_on: string;
    ends_on: string | null;
    notice_days: number;
    renewal: string;
    renewal_months: number | null;
    included_hours: number;
    carry_over: boolean;
    extra_rate: number;
    sla_policy_id: number | null;
};
type Props = {
    contract: (Values & { id: number; number: string }) | null;
    start: Partial<Values>;
    clients: Option[];
    projects: (Option & { client_id: number | null })[];
    users: Option[];
    types: string[];
    renewals: string[];
    currencies: string[];
    templates: Template[];
    policies: Option[];
};

const words = [':client', ':client_address', ':company', ':company_address', ':title', ':number', ':value', ':starts_on', ':ends_on', ':notice_days', ':hours', ':extra_rate'];

export default function ContractForm({ contract, start, clients, projects, users, types, renewals, currencies, templates, policies }: Props) {
    const from: Partial<Values> = contract ?? start;
    const plain = (amount?: number) => (amount ? String(amount / 10 ** currencyDecimals(from.currency ?? currencies[0])) : '');
    const form = useForm<FormValues>({
        client_id: String(from.client_id ?? clients[0]?.id ?? ''),
        project_id: String(from.project_id ?? ''),
        quotation_id: from.quotation_id ?? null,
        owner_id: String(from.owner_id ?? ''),
        type: from.type ?? types[0],
        title: from.title ?? '',
        body: from.body ?? '',
        on_paper: from.on_paper ?? false,
        file: null,
        currency: from.currency ?? currencies[0],
        value: plain(from.value),
        starts_on: from.starts_on ?? isoDate(),
        ends_on: from.ends_on ?? '',
        notice_days: String(from.notice_days ?? 30),
        renewal: from.renewal ?? 'manual',
        renewal_months: String(from.renewal_months ?? ''),
        included_hours: String(from.included_hours || ''),
        carry_over: from.carry_over ?? false,
        extra_rate: plain(from.extra_rate),
        sla_policy_id: from.sla_policy_id ?? '',
    });
    const [template, setTemplate] = useState('');
    const d = form.data;
    const errors = form.errors as Partial<Record<string, string>>;
    const chosen = templates.find((x) => String(x.id) === template);
    const set = (name: string, value: FormValues[string]) => form.setData((v) => ({ ...v, [name]: value, ...(name === 'client_id' ? { project_id: '', quotation_id: null } : {}) }));
    const choose = (id: string) => {
        const next = templates.find((x) => String(x.id) === id);
        // A text that somebody has worked on is not thrown away without asking.
        const own = !!d.body && !templates.some((x) => x.body === d.body);

        if (next && (!own || window.confirm(t('Replace the text you have written?')))) {
            setTemplate(id);
            form.setData((v) => ({ ...v, body: next.body, type: next.type }));
        }
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (contract) {
            form.put(`/office/contracts/${contract.id}`);
        } else {
            form.post('/office/contracts');
        }
    };
    const fields = (list: (FieldDef | false)[]) => <FormFields fields={list.filter((f) => f !== false)} data={d} errors={errors} onChange={set} />;
    const support = ['maintenance', 'retainer', 'service', 'other'].includes(String(d.type));

    return (
        <>
            <PageHeader title={contract ? t('Edit :number', { number: contract.number }) : t('New contract')} subtitle={t('A director approves it before the client sees it')} icon="Signature" back={contract ? `/office/contracts/${contract.id}` : '/office/contracts'} />
            <form onSubmit={submit} className="grid max-w-5xl gap-5">
                <section className="card">
                    <h2 className="card-title mb-4">{t('The agreement')}</h2>
                    {fields([
                        { name: 'client_id', label: 'Client', type: 'select', options: clients, required: true, half: true },
                        { name: 'project_id', label: 'Project', type: 'select', options: projects.filter((p) => String(p.client_id) === d.client_id), none: 'No project', half: true },
                        { name: 'title', label: 'Title', required: true, placeholder: 'Support of the school system' },
                        { name: 'type', label: 'Type', type: 'select', options: named(types), half: true },
                        { name: 'owner_id', label: 'Responsible', type: 'select', options: users, none: 'Everybody in sales', half: true, hint: 'Is reminded before the contract ends.' },
                        { name: 'currency', label: 'Currency', type: 'select', options: currencies.map((c) => ({ id: c, name: c })), half: true },
                        { name: 'value', label: d.type === 'retainer' ? 'Price of each month' : 'Value', half: true, placeholder: '5,000,000', hint: 'Before tax. Leave empty when no money is agreed.' },
                    ])}
                </section>
                <section className="card">
                    <h2 className="card-title mb-4">{t('Time and renewal')}</h2>
                    {fields([
                        { name: 'starts_on', label: 'First day', type: 'date', required: true, half: true },
                        { name: 'ends_on', label: 'Last day', type: 'date', half: true, min: String(d.starts_on), required: d.renewal === 'automatic', hint: 'Leave empty if it has no end.' },
                        { name: 'notice_days', label: 'Days of notice', type: 'number', min: '0', max: '365', required: true, half: true },
                        { name: 'renewal', label: 'Renewal', type: 'select', options: renewals.map((r) => ({ id: r, name: { none: t('Ends for good'), manual: t('We prepare a new contract'), automatic: t('Goes on by itself') }[r] ?? r })), half: true },
                        d.renewal !== 'none' && { name: 'renewal_months', label: 'Months of one renewal', type: 'number', min: '1', max: '120', required: d.renewal === 'automatic', half: true },
                    ])}
                </section>
                {support && (
                    <section className="card">
                        <h2 className="card-title mb-4">{t('Support hours')}</h2>
                        {fields([
                            { name: 'included_hours', label: 'Hours in each month', type: 'number', step: '0.5', min: '0', half: true, hint: 'Leave empty when no hours are included.' },
                            { name: 'extra_rate', label: 'Price of each hour above that', half: true },
                            { name: 'sla_policy_id', label: 'How fast support answers', type: 'select', options: policies, none: 'The standard times', half: true },
                            { name: 'carry_over', label: 'Unused hours go to the next month', type: 'checkbox' },
                        ])}
                    </section>
                )}
                <section className="card">
                    <h2 className="card-title mb-4">{t('Text')}</h2>
                    {fields([
                        { name: 'on_paper', label: 'Both sides have signed this contract on paper already', type: 'checkbox', hint: 'Then the scan is the contract, and the client does not sign online.' },
                        !!d.on_paper && !contract && { name: 'file', label: 'Scan of the signed contract', type: 'file' },
                    ])}
                    {!d.on_paper && (
                        <div className="mt-4 grid gap-4">
                            <label className="block max-w-sm">
                                <span className="form-label block">{t('Start from a template')}</span>
                                <select className="form-select" value={template} onChange={(e) => choose(e.target.value)}>
                                    <option value="">{t('Choose a template')}</option>
                                    {templates.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                                </select>
                            </label>
                            {chosen && !chosen.reviewed && <p className="flex items-start gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900"><Icon name="Warning" size={18} className="mt-0.5 shrink-0" /> {t('No lawyer has read this template yet. Let one check the text before a client signs it.')}</p>}
                            {fields([{ name: 'body', label: 'Text of the contract', type: 'textarea', rows: 22, hint: 'Parts in [square brackets] must be filled in before approval.' }])}
                            <p className="text-xs text-(--o-muted)">{t('These words are replaced by themselves:')} {words.join('  ')}</p>
                        </div>
                    )}
                </section>
                <button type="submit" disabled={form.processing} className="btn-primary justify-self-end">{form.processing ? t('Saving…') : t('Save contract')}</button>
            </form>
        </>
    );
}
