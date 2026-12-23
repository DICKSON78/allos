import { usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { ReceptionNav } from '@/components/office/reception';
import { Avatar, DataTable, PageHeader, Tabs } from '@/components/office/ui';
import { formatDate, formatTime } from '@/lib/format';
import { t } from '@/lib/i18n';

type State = 'in_office' | 'remote' | 'field' | 'left' | 'on_leave' | 'not_in';
type Row = { id: number; name: string; job_title: string | null; phone: string | null; department: string | null; state: State; since: string | null; back_on: string | null; meeting: { until: string; room: string | null } | null };

const states: Record<State, [string, string]> = {
    in_office: ['In the office', 'success'],
    remote: ['Works remotely', 'info'],
    field: ['In the field', 'info'],
    left: ['Left', 'gray'],
    on_leave: ['On leave', 'warning'],
    not_in: ['Not here yet', 'gray'],
};

export default function WhoIsIn({ people }: { people: Row[] }) {
    const [view, setView] = useState<'all' | 'here' | 'away'>('all');
    const [query, setQuery] = useState('');
    usePoll(30000, { only: ['people'] });
    const here = (p: Row) => ['in_office', 'remote', 'field'].includes(p.state);
    const shown = people.filter((p) => (view === 'all' || (view === 'here') === here(p)) && [p.name, p.department, p.job_title].join(' ').toLowerCase().includes(query.toLowerCase()));

    return (
        <>
            <PageHeader title={t('Who is in')} subtitle={t('From the check-ins, leave and meetings of today')} icon="ClockUser" />
            <ReceptionNav />
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <Tabs name={t('Show')} active={view} onChange={setView} items={[{ key: 'all', label: 'Everybody' }, { key: 'here', label: 'At work' }, { key: 'away', label: 'Away' }]} />
                <input type="search" className="form-input max-w-56" placeholder={t('Name or department')} aria-label={t('Search')} value={query} onChange={(e) => setQuery(e.target.value)} />
            </div>
            <DataTable
                rows={shown}
                empty={t('Nobody found.')}
                icon="Users"
                columns={[
                    { label: 'Name', cell: (p) => <span className="flex items-center gap-3"><Avatar name={p.name} /><span><span className="block font-medium">{p.name}</span><span className="block text-xs text-(--o-muted)">{[p.job_title, p.department].filter(Boolean).join(' · ')}</span></span></span> },
                    { label: 'Now', cell: (p) => <><span className={`badge badge-${states[p.state][1]}`}>{t(states[p.state][0])}</span>{p.meeting && here(p) && <span className="mt-1 block text-xs text-(--o-danger)">{[t('In a meeting until :time', { time: formatTime(p.meeting.until) }), p.meeting.room].filter(Boolean).join(', ')}</span>}</> },
                    { label: 'Since', cell: (p) => (p.state === 'on_leave' ? t('Back :date', { date: formatDate(p.back_on) }) : formatTime(p.since)) },
                    { label: 'Phone', cell: (p) => (p.phone ? <a href={`tel:${p.phone.replaceAll(' ', '')}`} className="hover:text-(--o-primary)">{p.phone}</a> : '–') },
                ]}
            />
        </>
    );
}
