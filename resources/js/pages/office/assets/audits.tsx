import { Link } from '@inertiajs/react';
import { AssetNav } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import { DataTable, PageHeader, Pagination } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Audit = {
    id: number;
    name: string;
    location: Option | null;
    starter: Person;
    created_at: string;
    closed_at: string | null;
    items_count: number;
    checked_count: number;
    missing_count: number;
};

export default function Audits({
    audits,
    locations,
}: {
    audits: Paginated<Audit>;
    locations: Option[];
}) {
    return (
        <>
            <PageHeader
                title={t('Asset audits')}
                subtitle={t(
                    'Walk around and check that everything on the list is really there',
                )}
                icon="ListChecks"
            >
                <FormDialog
                    trigger={t('Start an audit')}
                    icon="Plus"
                    title={t('Start an audit')}
                    fields={[
                        {
                            name: 'name',
                            label: 'Name',
                            required: true,
                            placeholder: t('End of the year'),
                        },
                        {
                            name: 'location_id',
                            label: 'Where',
                            type: 'select',
                            options: locations,
                            none: 'Everywhere',
                        },
                    ]}
                    action="/office/asset-audits"
                    submit="Start"
                />
            </PageHeader>
            <AssetNav />
            <DataTable
                rows={audits.data}
                icon="ListChecks"
                empty={t('No audits yet.')}
                columns={[
                    {
                        label: 'Audit',
                        cell: (a) => (
                            <Link
                                href={`/office/asset-audits/${a.id}`}
                                className="font-medium text-(--o-primary-dark) hover:underline"
                            >
                                {a.name}
                            </Link>
                        ),
                    },
                    {
                        label: 'Where',
                        cell: (a) => a.location?.name ?? t('Everywhere'),
                    },
                    {
                        label: 'Started',
                        cell: (a) =>
                            `${formatDate(a.created_at)}, ${a.starter.name}`,
                    },
                    {
                        label: 'Checked',
                        cell: (a) => `${a.checked_count} / ${a.items_count}`,
                    },
                    { label: 'Missing', cell: (a) => a.missing_count },
                    {
                        label: 'Status',
                        cell: (a) => (
                            <span
                                className={`badge badge-${a.closed_at ? 'success' : 'warning'}`}
                            >
                                {t(a.closed_at ? 'Closed' : 'Open')}
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={audits} />
        </>
    );
}
