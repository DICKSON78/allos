import type { FieldDef } from '@/components/office/form';
import type { Option } from '@/types/office';

export const clientFields = (users: Option[]): FieldDef[] => [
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
            { id: 'active', name: 'Active' },
            { id: 'inactive', name: 'Inactive' },
        ],
        half: true,
    },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];
