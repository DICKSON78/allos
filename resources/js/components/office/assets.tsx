import { SubNav } from '@/components/office/sub-nav';
import type { SubPage } from '@/components/office/sub-nav';
import type { FieldDef } from '@/components/office/form';
import { label, t } from '@/lib/i18n';
import type { Option } from '@/types/office';

const pages: SubPage[] = [
    {
        path: '/office/assets',
        label: 'Register',
        icon: 'Laptop',
        can: 'assets.manage',
        also: ['/office/assets/'],
    },
    { path: '/office/my-equipment', label: 'My equipment', icon: 'User' },
    { path: '/office/asset-requests', label: 'Requests', icon: 'Tray' },
    {
        path: '/office/asset-maintenance',
        label: 'Maintenance',
        icon: 'GearSix',
        can: 'assets.manage',
    },
    {
        path: '/office/stock',
        label: 'Stock',
        icon: 'Package',
        can: 'assets.manage',
    },
    {
        path: '/office/asset-audits',
        label: 'Audits',
        icon: 'ListChecks',
        can: 'assets.manage',
        also: ['/office/asset-audits/'],
    },
    {
        path: '/office/asset-setup',
        label: 'Categories and locations',
        icon: 'Tag',
        can: 'assets.manage',
    },
];

export const AssetNav = () => <SubNav name="Assets" pages={pages} />;

export const choices = (values: string[]): Option[] =>
    values.map((v) => ({ id: v, name: label(v) }));

export type AssetOptions = {
    categories: Option[];
    locations: Option[];
    suppliers: Option[];
    conditions: string[];
    disposals: string[];
    kinds: string[];
    nextTag: string;
};

export const assetFields = (o: AssetOptions): FieldDef[] => [
    { name: 'tag', label: 'Tag', required: true, half: true },
    {
        name: 'asset_category_id',
        label: 'Category',
        type: 'select',
        half: true,
        required: true,
        options: o.categories,
    },
    { name: 'name', label: 'Name', required: true, half: true },
    { name: 'model', label: 'Brand and model', half: true },
    { name: 'serial_number', label: 'Serial number', half: true },
    {
        name: 'condition',
        label: 'Condition',
        type: 'select',
        half: true,
        options: choices(o.conditions),
    },
    {
        name: 'location_id',
        label: 'Location',
        type: 'select',
        half: true,
        options: o.locations,
        none: 'Not set',
    },
    {
        name: 'supplier_id',
        label: 'Bought from',
        type: 'select',
        half: true,
        options: o.suppliers,
        none: 'Not set',
    },
    { name: 'purchased_on', label: 'Purchased', type: 'date', half: true },
    { name: 'warranty_until', label: 'Warranty until', type: 'date', half: true },
    { name: 'cost', label: 'Price (TZS)', half: true, placeholder: '2,400,000' },
    {
        name: 'residual_value',
        label: 'Value at the end of its life (TZS)',
        half: true,
    },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
];

export const requestFields = (categories: Option[]): FieldDef[] => [
    {
        name: 'asset_category_id',
        label: 'What do you need?',
        type: 'select',
        required: true,
        options: categories,
    },
    { name: 'reason', label: 'Reason', required: true },
    { name: 'needed_on', label: 'Needed by', type: 'date' },
];

export const jobFields = (
    kinds: string[],
    suppliers: Option[],
    assets?: Option[],
): FieldDef[] => [
    ...(assets
        ? [
              {
                  name: 'asset_id',
                  label: 'Asset',
                  type: 'select' as const,
                  options: assets,
                  required: true,
              },
          ]
        : []),
    {
        name: 'kind',
        label: 'Type',
        type: 'select',
        half: true,
        options: choices(kinds),
    },
    {
        name: 'status',
        label: 'Status',
        type: 'select',
        half: true,
        options: choices([
            'planned',
            'reported',
            'in_progress',
            'done',
            'cancelled',
        ]),
        hint: 'While it is in progress, the asset cannot be given to anyone.',
    },
    { name: 'description', label: 'What has to be done', required: true },
    { name: 'planned_on', label: 'Planned for', type: 'date', half: true },
    { name: 'completed_on', label: 'Finished on', type: 'date', half: true },
    {
        name: 'supplier_id',
        label: 'Done by',
        type: 'select',
        half: true,
        options: suppliers,
        none: 'Our own team',
    },
    { name: 'cost', label: 'Cost (TZS)', half: true },
    { name: 'result', label: t('Result') },
];
