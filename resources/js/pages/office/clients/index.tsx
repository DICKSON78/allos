import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { clientFields } from '@/components/office/client-fields';
import { Segments, TagChip } from '@/components/office/crm';
import type { CustomField, SegmentBar, Tag } from '@/components/office/crm';
import { StatusTabs } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import { DataTable, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Client = { id: number; name: string; phone: string | null; projects_count: number; open_deals: number; industry: string | null; status: string; owner: Person | null; last_contact: string | null; tags: Tag[] };
type Props = { clients: Paginated<Client>; status: string | null; statuses: string[]; search: string; segments: SegmentBar; users: Option[]; sources: string[]; custom: CustomField[] };

export default function Clients(props: Props) {
    const { clients, status, statuses, search, segments } = props;
    const page = usePage();
    const [text, setText] = useState(search);
    const query = page.url.split('?')[1];
    const same = segments.segment ? { segment: segments.segment } : segments.rules.length ? { rules: JSON.stringify(segments.rules), match: segments.match } : {};
    const address = (over: Record<string, string | number | null>) => {
        const all = Object.entries({ ...same, status, search, ...over }).filter(([, v]) => v !== null && v !== '');

        return `/office/clients?${new URLSearchParams(all.map(([k, v]) => [k, String(v)]))}`;
    };

    return (
        <>
            <PageHeader title={t('Clients')} subtitle={t('Organizations Allos works for, or may work for soon')} icon="Handshake">
                {page.props.auth.can.includes('crm.admin') && (
                    <FormDialog
                        trigger={t('Import')}
                        icon="UploadSimple"
                        variant="outline"
                        title={t('Import clients')}
                        subtitle={t('Upload a CSV file with at least the column name. The import template shows the others. If one line is wrong, nothing is added.')}
                        fields={[
                            { name: 'file', label: 'CSV file', type: 'file', required: true },
                            { name: 'update', label: 'Fill in what is missing at clients that are here already', type: 'checkbox' },
                        ]}
                        action="/office/clients/import"
                        submit="Import"
                    />
                )}
                <FormDialog trigger={t('Add client')} icon="Plus" title={t('Add client')} fields={clientFields(props)} initial={{ status: 'active' }} action="/office/clients" />
            </PageHeader>
            <SalesNav />
            <StatusTabs all={statuses} current={status} href={(s) => address({ status: s })} />
            <Segments bar={segments} url="/office/clients" keep={{ status, search }} />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); router.get(address({ search: text }), {}, { preserveState: true }); }}>
                    <input type="search" className="form-input max-w-64" placeholder={t('Name, person, email or phone')} aria-label={t('Find a client')} value={text} onChange={(e) => setText(e.target.value)} />
                    <button type="submit" className="btn-outline">{t('Find')}</button>
                </form>
                <span className="ml-auto flex flex-wrap items-center gap-3 text-xs font-medium text-(--o-primary-dark)">
                    <span className="font-normal text-(--o-muted)">{t(':n clients', { n: clients.total })}</span>
                    {page.props.auth.can.includes('crm.admin') && <a href="/office/clients/import-template" className="hover:underline">{t('Import template')}</a>}
                    <a href={`/office/clients/export${query ? `?${query}` : ''}`} className="hover:underline">CSV</a>
                </span>
            </div>
            <DataTable
                rows={clients.data}
                empty={t('No clients found.')}
                icon="Handshake"
                columns={[
                    { label: 'Name', cell: (c) => <><Link href={`/office/clients/${c.id}`} className="font-medium text-(--o-primary-dark) hover:underline">{c.name}</Link>{c.tags.length > 0 && <span className="mt-1 flex flex-wrap gap-1">{c.tags.map((x) => <TagChip key={x.id} tag={x} />)}</span>}</> },
                    { label: 'Phone', cell: (c) => c.phone ?? '–' },
                    { label: 'Industry', cell: (c) => c.industry ?? '–' },
                    { label: 'Responsible', cell: (c) => c.owner?.name ?? '–' },
                    { label: 'Last contact', cell: (c) => formatDate(c.last_contact) },
                    { label: 'Open deals', cell: (c) => c.open_deals },
                    { label: 'Projects', cell: (c) => c.projects_count },
                    { label: 'Status', cell: (c) => <Status value={c.status} /> },
                ]}
            />
            <Pagination page={clients} />
        </>
    );
}
