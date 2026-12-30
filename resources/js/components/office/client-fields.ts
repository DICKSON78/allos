import { customFields } from '@/components/office/crm';
import type { CustomField } from '@/components/office/crm';
import type { FieldDef } from '@/components/office/form';
import { label } from '@/lib/i18n';
import type { Option } from '@/types/office';

export const clientFields = ({ users, sources, custom }: { users: Option[]; sources: string[]; custom: CustomField[] }): FieldDef[] => [
    { name: 'name', label: 'Name', required: true },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'address', label: 'Address', half: true },
    { name: 'tax_id', label: 'TIN', half: true },
    { name: 'industry', label: 'Industry', half: true },
    { name: 'website', label: 'Website', type: 'url', placeholder: 'https://', half: true },
    { name: 'owner_id', label: 'Responsible', type: 'select', options: users, none: 'Nobody yet', half: true },
    {
        name: 'status',
        label: 'Status',
        type: 'select',
        options: [
            { id: 'prospect', name: 'Prospect' },
            { id: 'active', name: 'Active' },
            { id: 'inactive', name: 'Inactive' },
        ],
        half: true,
    },
    { name: 'source', label: 'Where the client came from', type: 'select', options: sources.map((s) => ({ id: s, name: label(s) })), none: 'Not known', half: true },
    ...customFields(custom),
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];
