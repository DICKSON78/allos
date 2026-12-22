import type { FieldDef } from '@/components/office/form';

export const clientFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'phone', label: 'Phone', half: true },
    { name: 'address', label: 'Address', half: true },
    { name: 'tax_id', label: 'TIN', half: true },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
];
