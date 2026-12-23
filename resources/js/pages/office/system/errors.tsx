import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { SystemNav } from '@/components/office/system';
import { ActionButton, DataTable, Modal, PageHeader, Pagination } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Problem = {
    id: number;
    source: 'server' | 'browser';
    class: string;
    message: string;
    place: string | null;
    trace: string | null;
    url: string | null;
    count: number;
    first_at: string;
    last_at: string;
    resolved_at: string | null;
    user: { name: string } | null;
};

export default function Errors({ errors, status }: { errors: Paginated<Problem>; status: string }) {
    const [open, setOpen] = useState<Problem | null>(null);

    return (
        <>
            <PageHeader title={t('Errors')} subtitle={t('Mistakes of the program, on the server and in the browsers of people')} icon="Bug" />
            <SystemNav />
            <nav className="tabs mb-4" aria-label={t('Status')}>
                {['open', 'solved'].map((s) => (
                    <Link key={s} href={`/office/system/errors?status=${s}`} className="tab" aria-pressed={status === s}>{label(s)}</Link>
                ))}
            </nav>
            <DataTable
                rows={errors.data}
                icon="CheckCircle"
                empty={status === 'open' ? t('No open errors.') : t('Nothing here yet.')}
                columns={[
                    {
                        label: 'Error',
                        cell: (e) => (
                            <button type="button" className="max-w-xl text-left" onClick={() => setOpen(e)}>
                                <span className="line-clamp-2 font-medium wrap-anywhere text-(--o-primary-dark) hover:underline">{e.message || e.class}</span>
                                <span className="block text-xs text-(--o-muted) wrap-anywhere">{[t(e.source === 'server' ? 'Server' : 'Browser'), e.place].filter(Boolean).join(', ')}</span>
                            </button>
                        ),
                    },
                    { label: 'Times', cell: (e) => e.count },
                    {
                        label: 'Last time',
                        cell: (e) => (
                            <>
                                {formatDateTime(e.last_at)}
                                <span className="block text-xs text-(--o-muted)">{e.user?.name}</span>
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        cell: (e) => <ActionButton href={`/office/system/errors/${e.id}/resolve`} icon={e.resolved_at ? 'ArrowCounterClockwise' : 'Check'}>{t(e.resolved_at ? 'Open again' : 'Solved')}</ActionButton>,
                    },
                ]}
            />
            <Pagination page={errors} />
            {open && (
                <Modal open wide onClose={() => setOpen(null)} title={open.class.split('\\').pop() ?? open.class} subtitle={open.message}>
                    <dl className="grid gap-x-4 gap-y-2 sm:grid-cols-[auto_1fr]">
                        <dt className="text-(--o-muted)">{t('Place')}</dt>
                        <dd className="wrap-anywhere">{open.place ?? '–'}</dd>
                        <dt className="text-(--o-muted)">{t('Page')}</dt>
                        <dd className="wrap-anywhere">{open.url ?? '–'}</dd>
                        <dt className="text-(--o-muted)">{t('First time')}</dt>
                        <dd>{formatDateTime(open.first_at)}</dd>
                    </dl>
                    {open.trace && <pre className="mt-4 max-h-96 overflow-auto rounded-xl bg-(--o-tint) p-3 text-xs">{open.trace}</pre>}
                </Modal>
            )}
        </>
    );
}
