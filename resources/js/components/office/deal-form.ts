import { customFields, customValues, typed } from '@/components/office/crm';
import type { Custom, CustomField, Tag } from '@/components/office/crm';
import type { FieldDef } from '@/components/office/form';
import { label } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

export type Stage = { id: number; name: string; chance: number; cold_days: number | null; todo: string | null; todo_days: number | null; on_quote: boolean };
export type Deal = {
    id: number;
    title: string;
    status: string;
    client_id: number;
    client: Person & { status?: string; contacts?: Person[] };
    contact_id: number | null;
    pipeline_stage_id: number;
    owner_id: number | null;
    owner: Person | null;
    currency: string;
    value: number;
    expected_on: string | null;
    source: string;
    stage_since: string;
    closed_at: string | null;
    lost_reason: string | null;
    lost_note: string | null;
    notes: string | null;
    custom: Custom;
    tags: Tag[];
    created_at: string;
    next_due?: string | null;
    quotations_count?: number;
};
export type DealChoices = { clients: Option[]; users: Option[]; sources: string[]; reasons: string[]; currencies: string[]; services: string[]; custom: CustomField[]; allStages: Option[] };

/** The client of a deal stays. Its people can be chosen once the deal is there. */
export const dealFields = (c: DealChoices, deal?: Deal): FieldDef[] => [
    { name: 'title', label: 'What could be sold', required: true, placeholder: c.services[0] },
    deal
        ? { name: 'contact_id', label: 'Contact person', type: 'select', options: deal.client.contacts ?? [], none: 'Nobody yet', half: true }
        : { name: 'client_id', label: 'Client', type: 'select', options: c.clients, required: true, half: true },
    ...(!deal || deal.status === 'open' ? [{ name: 'pipeline_stage_id', label: 'Stage', type: 'select', options: c.allStages, half: true } as FieldDef] : []),
    { name: 'currency', label: 'Currency', type: 'select', options: c.currencies.map((x) => ({ id: x, name: x })), half: true },
    { name: 'value', label: 'Expected value', half: true, placeholder: '5,000,000' },
    { name: 'expected_on', label: 'Expected to close on', type: 'date', half: true },
    { name: 'owner_id', label: 'Responsible', type: 'select', options: c.users, none: 'Nobody yet', half: true },
    { name: 'source', label: 'Where it came from', type: 'select', options: c.sources.map((s) => ({ id: s, name: label(s) })), half: true },
    ...customFields(c.custom),
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];

export const dealValues = (d: Deal, custom: CustomField[]) => ({
    title: d.title,
    contact_id: d.contact_id,
    pipeline_stage_id: d.pipeline_stage_id,
    currency: d.currency,
    value: typed(d.value, d.currency),
    expected_on: d.expected_on,
    owner_id: d.owner_id,
    source: d.source,
    notes: d.notes,
    ...customValues(custom, d.custom),
});
