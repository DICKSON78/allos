import { Link } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import { ReceptionNav, messageFields } from '@/components/office/reception';
import type { PhoneMessage } from '@/components/office/reception';
import { ActionButton, DataTable, PageHeader, Pagination } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated } from '@/types/office';

export default function Messages({ messages, open, users }: { messages: Paginated<PhoneMessage>; open: boolean; users: Option[] }) {
    const fields = messageFields(users);

    return (
        <>
            <PageHeader title={t('Calls and messages')} subtitle={t('Written down for colleagues who could not be reached')} icon="PhoneCall">
                <FormDialog trigger={t('Take a message')} icon="Plus" title={t('Take a message')} fields={fields} action="/office/reception/messages" submit="Send" />
            </PageHeader>
            <ReceptionNav />
            <div className="tabs mb-4">
                <Link href="/office/reception/messages" className="tab" aria-pressed={!open}>{t('All')}</Link>
                <Link href="/office/reception/messages?open=1" className="tab" aria-pressed={open}>{t('Not read yet')}</Link>
            </div>
            <DataTable
                rows={messages.data}
                empty={t('No messages.')}
                icon="PhoneCall"
                columns={[
                    { label: 'From', cell: (m) => <><span className="font-medium">{m.caller}</span><span className="block text-xs text-(--o-muted)">{[m.organization, m.phone].filter(Boolean).join(' · ')}</span></> },
                    { label: 'For', cell: (m) => m.user?.name },
                    {
                        label: 'Message',
                        cell: (m) => (
                            <span className="block max-w-md min-w-52 break-words whitespace-pre-line">
                                {m.body}
                                <span className="mt-1 flex flex-wrap gap-1.5">
                                    {m.urgent && <span className="badge badge-danger">{t('Urgent')}</span>}
                                    {m.call_back && <span className="badge badge-warning">{t('Call back')}</span>}
                                </span>
                            </span>
                        ),
                    },
                    { label: 'Taken', cell: (m) => <>{formatDateTime(m.created_at)}<span className="block text-xs text-(--o-muted)">{m.taker?.name}</span></> },
                    { label: 'Status', cell: (m) => <span className={`badge badge-${m.done_at ? 'success' : 'warning'}`}>{m.done_at ? t('Done') : t('Waiting')}</span> },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (m) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit message')} fields={fields} initial={{ user_id: m.user_id, caller: m.caller, phone: m.phone, organization: m.organization, body: m.body, urgent: m.urgent, call_back: m.call_back }} action={`/office/reception/messages/${m.id}`} method="put" />
                                <ActionButton href={`/office/reception/messages/${m.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this message?')} />
                            </span>
                        ),
                    },
                ]}
            />
            <Pagination page={messages} />
        </>
    );
}
