import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { DonutChart } from '@/components/donut';
import { Icon } from '@/components/icon';
import { AssetNav, assetFields } from '@/components/office/assets';
import type { AssetOptions } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import { money, tzs } from '@/components/office/payroll-nav';
import {
    DataTable,
    PageHeader,
    Pagination,
    Panel,
    StatTile,
    Status,
} from '@/components/office/ui';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Row = {
    id: number;
    tag: string;
    name: string;
    model: string | null;
    serial_number: string | null;
    status: string;
    condition: string;
    cost: number;
    book_value: number;
    category: Option | null;
    location: Option | null;
    current_assignment: { user: Person; accepted_at: string | null } | null;
};

type Props = AssetOptions & {
    assets: Paginated<Row>;
    filter: { search?: string; status?: string; category?: string };
    counts: Record<string, number>;
    cost: number;
    bookValue: number;
};

const colors: Record<string, string> = {
    available: '#8fd0f2',
    assigned: '#2c3892',
    repair: '#109fe3',
    lost: '#c3cfe0',
};

export default function Assets(props: Props) {
    const { assets, filter, counts, cost, bookValue } = props;
    const [search, setSearch] = useState(filter.search ?? '');
    const apply = (change: Record<string, string>) =>
        router.get(
            '/office/assets',
            Object.fromEntries(
                Object.entries({ ...filter, search, ...change }).filter(
                    ([, v]) => v,
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );
    const total = Object.keys(colors).reduce((n, s) => n + (counts[s] ?? 0), 0);

    return (
        <>
            <PageHeader
                title={t('Company assets')}
                subtitle={t('Everything the company owns, and who has it')}
                icon="Laptop"
            >
                <a href="/office/assets/labels" className="btn-outline">
                    <Icon name="Tag" size={16} />
                    {t('QR labels')}
                </a>
                <a href="/office/assets/export" className="btn-outline">
                    <Icon name="DownloadSimple" size={16} />
                    CSV
                </a>
                {props.categories.length > 0 ? (
                    <FormDialog
                        trigger={t('Add asset')}
                        icon="Plus"
                        wide
                        title={t('Add asset')}
                        fields={assetFields(props)}
                        initial={{ tag: props.nextTag, condition: 'new' }}
                        action="/office/assets"
                    />
                ) : (
                    <Link href="/office/asset-setup" className="btn-primary">
                        {t('Add a category first')}
                    </Link>
                )}
            </PageHeader>
            <AssetNav />
            <div className="mb-5 grid items-stretch gap-5 xl:grid-cols-2">
                <Panel title={t('Where they are')} icon="ChartBar">
                    <DonutChart
                        label={t('Assets by status')}
                        total={total}
                        unit={t('assets')}
                        parts={Object.entries(colors).map(([s, color]) => ({
                            name: label(s),
                            value: counts[s] ?? 0,
                            color,
                        }))}
                    />
                </Panel>
                <div className="grid content-start gap-4">
                    <StatTile
                        name={t('Paid for them')}
                        value={tzs(cost)}
                        icon="Money"
                    />
                    <StatTile
                        name={t('Worth now, after wear')}
                        value={tzs(bookValue)}
                        icon="ChartLineUp"
                    />
                </div>
            </div>
            <form
                className="mb-4 flex flex-wrap gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    apply({});
                }}
            >
                <input
                    type="search"
                    className="form-input max-w-72"
                    placeholder={t('Tag, name, serial number or person')}
                    aria-label={t('Search assets')}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select
                    className="form-select w-auto"
                    aria-label={t('Status')}
                    value={filter.status ?? ''}
                    onChange={(e) => apply({ status: e.target.value })}
                >
                    <option value="">{t('In use')}</option>
                    {['available', 'assigned', 'repair', 'lost', 'disposed'].map(
                        (s) => (
                            <option key={s} value={s}>
                                {label(s)}
                            </option>
                        ),
                    )}
                </select>
                <select
                    className="form-select w-auto"
                    aria-label={t('Category')}
                    value={filter.category ?? ''}
                    onChange={(e) => apply({ category: e.target.value })}
                >
                    <option value="">{t('All categories')}</option>
                    {props.categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </select>
                <button type="submit" className="btn-outline">
                    <Icon name="MagnifyingGlass" size={16} />
                    {t('Search')}
                </button>
            </form>
            <DataTable
                rows={assets.data}
                icon="Laptop"
                empty={t('No assets found.')}
                columns={[
                    {
                        label: 'Asset',
                        cell: (a) => (
                            <>
                                <Link
                                    href={`/office/assets/${a.id}`}
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {a.name}
                                </Link>
                                <p className="text-xs text-(--o-muted)">
                                    {[a.tag, a.model, a.serial_number]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </>
                        ),
                    },
                    { label: 'Category', cell: (a) => a.category?.name ?? '–' },
                    {
                        label: 'With',
                        cell: (a) => (
                            <>
                                {a.current_assignment?.user.name ??
                                    a.location?.name ??
                                    '–'}
                                {a.current_assignment &&
                                    !a.current_assignment.accepted_at && (
                                        <p className="text-xs text-amber-700">
                                            {t('Not signed yet')}
                                        </p>
                                    )}
                            </>
                        ),
                    },
                    {
                        label: 'Worth now',
                        className: money,
                        cell: (a) => (a.cost ? tzs(a.book_value) : '–'),
                    },
                    { label: 'Condition', cell: (a) => label(a.condition) },
                    { label: 'Status', cell: (a) => <Status value={a.status} /> },
                ]}
            />
            <Pagination page={assets} />
        </>
    );
}
