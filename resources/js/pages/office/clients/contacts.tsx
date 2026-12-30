import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { SalesNav } from '@/components/office/sales';
import { DataTable, PageHeader, Pagination } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import type { Paginated, Person } from '@/types/office';

type Contact = { id: number; name: string; position: string | null; email: string | null; phone: string | null; is_primary: boolean; client: Person };
const link = 'text-(--o-primary-dark) hover:underline';

export default function Contacts({ contacts, search }: { contacts: Paginated<Contact>; search: string }) {
    const [text, setText] = useState(search);

    return (
        <>
            <PageHeader title={t('Contacts')} subtitle={t('The people at our clients')} icon="AddressBook" />
            <SalesNav />
            <form className="mb-4 flex gap-2" onSubmit={(e) => { e.preventDefault(); router.get('/office/contacts', text ? { search: text } : {}, { preserveState: true }); }}>
                <input type="search" className="form-input max-w-64" placeholder={t('Name, client, email or phone')} aria-label={t('Find a contact')} value={text} onChange={(e) => setText(e.target.value)} />
                <button type="submit" className="btn-outline">{t('Find')}</button>
            </form>
            <DataTable
                rows={contacts.data}
                empty={t('No contacts found.')}
                icon="AddressBook"
                columns={[
                    { label: 'Name', cell: (c) => <span className="font-medium">{c.name}{c.is_primary && <span className="ml-2 text-xs font-normal text-(--o-muted)">{t('First contact')}</span>}</span> },
                    { label: 'Client', cell: (c) => <Link href={`/office/clients/${c.client.id}`} className={link}>{c.client.name}</Link> },
                    { label: 'Position', cell: (c) => c.position ?? '–' },
                    { label: 'Email', cell: (c) => (c.email ? <a href={`mailto:${c.email}`} className={link}>{c.email}</a> : '–') },
                    { label: 'Phone', cell: (c) => (c.phone ? <a href={`tel:${c.phone.replaceAll(' ', '')}`} className={`${link} whitespace-nowrap`}>{c.phone}</a> : '–') },
                ]}
            />
            <Pagination page={contacts} />
        </>
    );
}
