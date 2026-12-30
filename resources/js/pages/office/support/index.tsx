import { Link, router, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { named } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { SupportNav, TicketTable } from '@/components/office/support';
import type { TicketRow } from '@/components/office/support';
import { PageHeader, Pagination } from '@/components/office/ui';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Filter = { queue: string; priority: string | null; client: number | null; assignee: number | null; search: string | null };
type Props = {
    tickets: Paginated<TicketRow>;
    filter: Filter;
    manage: boolean;
    queues: { id: string; count: number | null }[];
    kinds: string[];
    priorities: string[];
    channels: string[];
    users: Option[];
    clients: Option[];
};

const names: Record<string, string> = { unassigned: 'Nobody has it', mine: 'Mine', overdue: 'Late', waiting: 'Wait for the client', open: 'All open', done: 'Done', spam: 'Spam', all: 'All' };

export default function Tickets(p: Props) {
    const { filter } = p;
    const [search, setSearch] = useState(filter.search ?? '');
    const query = (f: Partial<Filter>) => Object.fromEntries(Object.entries({ ...filter, search, ...f }).filter(([, v]) => v)) as Record<string, string>;
    const go = (f: Partial<Filter>) => router.get('/office/support', query(f), { preserveState: true, preserveScroll: true });
    const choice = (name: 'priority' | 'client' | 'assignee', all: string, options: Option[]) => (
        <select className="form-select max-w-48" aria-label={t(all)} value={filter[name] ?? ''} onChange={(e) => go({ [name]: e.target.value || null })}>
            <option value="">{t(all)}</option>
            {options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
    );

    usePoll(30000, { only: ['tickets', 'queues'] });

    return (
        <>
            <PageHeader title={t('Support')} subtitle={p.manage ? t('What clients need, and by when we promised to help') : t('Tickets that you were given or follow')} icon="Lifebuoy">
                <a href={`/office/support/export?${new URLSearchParams(query({}))}`} className="btn-outline"><Icon name="DownloadSimple" size={16} /> CSV</a>
                {p.manage && (
                    <FormDialog
                        trigger={t('New ticket')}
                        icon="Plus"
                        wide
                        title={t('New ticket')}
                        subtitle={t('For a client who called, wrote on WhatsApp or came to the office.')}
                        fields={[
                            { name: 'client_id', label: 'Client', type: 'select', options: p.clients, none: 'Not a client yet', half: true },
                            { name: 'channel', label: 'How they asked', type: 'select', options: named(p.channels), half: true },
                            { name: 'name', label: 'Who asked', half: true, hint: 'Empty: the name of the client.' },
                            { name: 'email', label: 'Email', type: 'email', half: true, hint: 'Answers go here. Empty: the address of the client.' },
                            { name: 'phone', label: 'Phone', half: true },
                            { name: 'assignee_id', label: 'Responsible', type: 'select', options: p.users, none: 'Nobody yet', half: true },
                            { name: 'kind', label: 'Kind', type: 'select', options: named(p.kinds), half: true },
                            { name: 'priority', label: 'Priority', type: 'select', options: named(p.priorities), half: true },
                            { name: 'subject', label: 'Subject', required: true },
                            { name: 'body', label: 'What do they need?', type: 'textarea', rows: 5, required: true, hint: 'The client can read this.' },
                        ]}
                        initial={{ priority: 'medium' }}
                        action="/office/support"
                        submit="Open ticket"
                    />
                )}
            </PageHeader>
            <SupportNav />
            <nav className="tabs mb-4" aria-label={t('Lists')}>
                {p.queues.map((q) => (
                    <Link key={q.id} href="/office/support" data={{ ...query({}), queue: q.id }} className="tab" aria-pressed={filter.queue === q.id} preserveState preserveScroll>
                        {t(names[q.id] ?? label(q.id))}
                        {!!q.count && <b className="tabular-nums">{q.count}</b>}
                    </Link>
                ))}
            </nav>
            <form className="mb-4 flex flex-wrap items-center gap-2.5" onSubmit={(e: FormEvent) => { e.preventDefault(); go({}); }}>
                <input type="search" className="form-input max-w-64" placeholder={t('Number, subject, name or email')} aria-label={t('Search')} value={search} onChange={(e) => setSearch(e.target.value)} />
                {choice('priority', 'Every priority', named(p.priorities))}
                {p.manage && choice('client', 'Every client', p.clients)}
                {p.manage && choice('assignee', 'Everybody', p.users)}
                <button type="submit" className="btn-outline">{t('Search')}</button>
            </form>
            <TicketTable tickets={p.tickets.data} empty={filter.queue === 'overdue' ? t('Nothing is late.') : t('No tickets here.')} />
            <Pagination page={p.tickets} />
        </>
    );
}
