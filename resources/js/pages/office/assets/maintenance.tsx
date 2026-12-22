import { Link } from '@inertiajs/react';
import { AssetNav, jobFields } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import { money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Job = {
    id: number;
    asset: { id: number; tag: string; name: string };
    kind: string;
    description: string;
    status: string;
    planned_on: string | null;
    completed_on: string | null;
    supplier_id: number | null;
    supplier: Option | null;
    reporter: Person;
    cost: number;
    result: string | null;
};

export default function Maintenance({
    jobs,
    assets,
    suppliers,
    kinds,
}: {
    jobs: Paginated<Job>;
    assets: Option[];
    suppliers: Option[];
    kinds: string[];
}) {
    return (
        <>
            <PageHeader
                title={t('Maintenance')}
                subtitle={t('Repairs, services and inspections')}
                icon="GearSix"
            >
                {assets.length > 0 && (
                    <FormDialog
                        trigger={t('Plan maintenance')}
                        icon="Plus"
                        title={t('Plan maintenance')}
                        fields={jobFields(kinds, suppliers, assets)}
                        action="/office/asset-maintenance"
                    />
                )}
            </PageHeader>
            <AssetNav />
            <DataTable
                rows={jobs.data}
                icon="GearSix"
                empty={t('No maintenance yet.')}
                columns={[
                    {
                        label: 'Asset',
                        cell: (j) => (
                            <>
                                <Link
                                    href={`/office/assets/${j.asset.id}`}
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {j.asset.name}
                                </Link>
                                <p className="text-xs text-(--o-muted)">
                                    {j.asset.tag}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Work',
                        cell: (j) => (
                            <>
                                {j.description}
                                <p className="text-xs text-(--o-muted)">
                                    {label(j.kind)} · {j.reporter.name}
                                    {j.result && ` · ${j.result}`}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Date',
                        cell: (j) => formatDate(j.completed_on ?? j.planned_on),
                    },
                    {
                        label: 'Done by',
                        cell: (j) => j.supplier?.name ?? '–',
                    },
                    {
                        label: 'Cost',
                        className: money,
                        cell: (j) => (j.cost ? tzs(j.cost) : '–'),
                    },
                    { label: 'Status', cell: (j) => <Status value={j.status} /> },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (j) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={`${j.asset.tag} ${j.asset.name}`}
                                    fields={jobFields(kinds, suppliers)}
                                    initial={{
                                        kind: j.kind,
                                        status: j.status,
                                        description: j.description,
                                        planned_on: j.planned_on,
                                        completed_on: j.completed_on,
                                        supplier_id: j.supplier_id,
                                        cost: j.cost,
                                        result: j.result,
                                    }}
                                    action={`/office/asset-maintenance/${j.id}`}
                                    method="put"
                                />
                                <ActionButton
                                    href={`/office/asset-maintenance/${j.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this record?')}
                                />
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={jobs} />
        </>
    );
}
