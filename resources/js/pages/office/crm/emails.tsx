import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/office/form';
import { EmailList, MailTabs, NoMail } from '@/components/office/mail';
import type { EmailRow } from '@/components/office/mail';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, DataTable, Empty, PageHeader, Pagination } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Out = { id: number; email: string; out_at: string; out_how: string };
type Props = { box: string; search: string; unread: number; failed: number; emails: Paginated<EmailRow> | null; out: Paginated<Out> | null; canMail: boolean; reads: boolean };
const how: Record<string, string> = { link: 'Pressed the link in an email', office: 'Told somebody of us', bounce: 'The address does not exist' };

export default function Emails({ box, search, unread, failed, emails, out, canMail, reads }: Props) {
    const [text, setText] = useState(search);
    const boxes = [['in', 'Received'], ['out', 'Sent'], ...(failed || box === 'failed' ? [['failed', 'Not sent']] : []), ['no', 'No mailings']];
    const url = (b: string, s = search) => `/office/crm/emails?${new URLSearchParams({ box: b, ...(s ? { search: s } : {}) })}`;

    return (
        <>
            <PageHeader title={t('Emails')} subtitle={t('What was written with leads and clients')} icon="EnvelopeSimple">
                {box === 'no' && <FormDialog trigger={t('Add an address')} icon="Plus" title={t('No more mailings to')} fields={[{ name: 'email', label: 'Email', type: 'email', required: true }]} action="/office/crm/mailings/out" />}
            </PageHeader>
            <SalesNav />
            <MailTabs unread={unread} />
            {!canMail && <NoMail />}
            {!reads && box === 'in' && <p className="mb-4 rounded-xl bg-(--o-tint) px-3 py-2">{t('Answers do not come in here yet, they go to the person who wrote. To have them here, turn on a mailbox under Set up, Email.')}</p>}
            <div className="mb-4 flex flex-wrap items-center gap-2.5">
                <nav className="tabs" aria-label={t('Box')}>
                    {boxes.map(([k, n]) => <Link key={k} href={url(k)} className="tab" aria-pressed={k === box}>{t(n)}</Link>)}
                </nav>
                <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); router.get(url(box, text)); }}>
                    <input type="search" className="form-input max-w-56" placeholder={t('Name, address or subject')} aria-label={t('Search')} value={text} onChange={(e) => setText(e.target.value)} />
                    <button type="submit" className="btn-outline">{t('Find')}</button>
                </form>
            </div>
            {emails && (
                <>
                    <div className="card">{emails.data.length ? <EmailList about emails={emails.data} /> : <Empty icon="EnvelopeSimple" message={t('Nothing here.')} />}</div>
                    <Pagination page={emails} />
                </>
            )}
            {out && (
                <>
                    <DataTable
                        rows={out.data}
                        empty={t('Everybody still wants our mailings.')}
                        icon="EnvelopeSimple"
                        columns={[
                            { label: 'Email', cell: (o) => <span className="break-all">{o.email}</span> },
                            { label: 'Since', cell: (o) => formatDate(o.out_at) },
                            { label: 'How', cell: (o) => t(how[o.out_how] ?? o.out_how) },
                            { label: '', className: 'text-right', cell: (o) => <ActionButton href="/office/crm/mailings/back" data={{ email: o.email }} confirm={t('Send mailings to :email again? Only do this when the person asked for it.', { email: o.email })}>{t('Allow again')}</ActionButton> },
                        ]}
                    />
                    <Pagination page={out} />
                </>
            )}
        </>
    );
}
