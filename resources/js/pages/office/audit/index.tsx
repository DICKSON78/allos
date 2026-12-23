import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Filters } from '@/components/office/filters';
import { AuditNav } from '@/components/office/system';
import { DataTable, Modal, PageHeader, Pagination, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

type Row = {
    id: number;
    actor: string | null;
    event: string;
    type: string;
    subject_id: string | null;
    label: string | null;
    closed: boolean;
    ip: string | null;
    path: string | null;
    created_at: string;
    changes: { field: string; old: string; new: string }[];
};
type Props = { audits: Paginated<Row>; filter: Record<string, string>; events: string[]; users: Option[]; types: Option[] };

export default function AuditLog({ audits, filter, events, users, types }: Props) {
    const [open, setOpen] = useState<Row | null>(null);
    const query = usePage().url.split('?')[1];

    return (
        <>
            <PageHeader title={t('Audit log')} subtitle={t('Who changed what, and when. Nobody can edit this list.')} icon="ClockCounterClockwise">
                <a href={`/office/audit/export${query ? `?${query}` : ''}`} className="btn-outline">{t('Export')}</a>
            </PageHeader>
            <AuditNav />
            <Filters
                url="/office/audit"
                value={filter}
                fields={[
                    { name: 'user', label: 'Person', type: 'select', none: t('Everybody'), options: users },
                    { name: 'type', label: 'Kind of record', type: 'select', none: t('All kinds'), options: types },
                    { name: 'event', label: 'What happened', type: 'select', none: t('Anything'), options: events.map((e) => ({ id: e, name: label(e) })) },
                    { name: 'q', label: 'Name or number of the record' },
                    { name: 'from', label: 'From', type: 'date' },
                    { name: 'to', label: 'Until', type: 'date' },
                ]}
            />
            <DataTable
                rows={audits.data}
                icon="ClockCounterClockwise"
                empty={t('Nothing found.')}
                columns={[
                    { label: 'Time', cell: (a) => formatDateTime(a.created_at) },
                    { label: 'Person', cell: (a) => a.actor ?? t('System') },
                    { label: 'What', cell: (a) => <Status value={a.event} /> },
                    {
                        label: 'Record',
                        cell: (a) => (
                            <>
                                <span className="font-medium">{t(a.type)}</span>
                                <span className="block max-w-xs truncate text-xs text-(--o-muted)">{[a.label, a.subject_id && `#${a.subject_id}`].filter(Boolean).join(' ')}</span>
                            </>
                        ),
                    },
                    {
                        label: 'Changes',
                        cell: (a) =>
                            a.closed ? (
                                <span className="text-(--o-muted)">{t('Only for people who see salaries')}</span>
                            ) : a.changes.length ? (
                                <button type="button" className="max-w-xs text-left text-(--o-primary-dark) hover:underline" onClick={() => setOpen(a)}>
                                    <span className="line-clamp-2">{a.changes.map((c) => c.field).join(', ')}</span>
                                </button>
                            ) : (
                                '–'
                            ),
                    },
                ]}
            />
            <Pagination page={audits} />
            {open && (
                <Modal open wide onClose={() => setOpen(null)} title={[t(open.type), open.label].filter(Boolean).join(': ')} subtitle={`${open.actor ?? t('System')}, ${formatDateTime(open.created_at)}`}>
                    <div className="overflow-x-auto">
                        <table className="re-table">
                            <thead>
                                <tr>
                                    <th>{t('Field')}</th>
                                    <th>{t('Before')}</th>
                                    <th>{t('After')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {open.changes.map((c) => (
                                    <tr key={c.field}>
                                        <td className="font-medium">{label(c.field)}</td>
                                        <td className="wrap-anywhere">{c.old}</td>
                                        <td className="wrap-anywhere">{c.new}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="mt-3 text-xs text-(--o-muted)">{[open.path, open.ip].filter(Boolean).join(', ')}</p>
                </Modal>
            )}
        </>
    );
}
