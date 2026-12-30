import { Link } from '@inertiajs/react';
import { right } from '@/components/office/finance';
import { SubNav } from '@/components/office/sub-nav';
import { DataTable, Status } from '@/components/office/ui';
import type { Column } from '@/components/office/ui';
import { formatDate, formatMoney } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Person } from '@/types/office';

export type ContractRow = { id: number; number: string; title: string; type: string; client: Person; owner: Person | null; currency: string; value: number; renewal: string; starts_on: string; ends_on: string | null; display_status: string };

export const contractLink = 'font-medium text-(--o-primary-dark) hover:underline';

export const ContractNav = () => (
    <SubNav
        name="Contracts"
        pages={[
            { path: '/office/contracts', label: 'Contracts', icon: 'Signature', also: ['/office/contracts/'] },
            { path: '/office/contract-templates', label: 'Templates', icon: 'FileText', can: 'crm.manage' },
        ]}
    />
);

/** The list of all contracts, and the short one on the page of a client. */
export function ContractTable({ contracts, empty, short }: { contracts: ContractRow[]; empty: string; short?: boolean }) {
    const columns: (Column<ContractRow> | false)[] = [
        {
            label: 'Contract',
            cell: (c) => (
                <>
                    <Link href={`/office/contracts/${c.id}`} className={contractLink}>{c.title}</Link>
                    <span className="block text-xs text-(--o-muted)">{[c.number, label(c.type)].join(' · ')}</span>
                </>
            ),
        },
        !short && { label: 'Client', cell: (c) => c.client.name },
        !short && { label: 'Value', className: right, cell: (c) => (c.value ? formatMoney(c.value, c.currency) : '–') },
        { label: 'Last day', cell: (c) => (c.ends_on ? formatDate(c.ends_on) : t('Open')) },
        !short && { label: 'Responsible', cell: (c) => c.owner?.name ?? '–' },
        { label: 'Status', cell: (c) => <Status value={c.display_status} /> },
    ];

    return <DataTable rows={contracts} empty={empty} icon="Signature" columns={columns.filter((c) => c !== false)} />;
}
