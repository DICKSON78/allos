import { Link } from '@inertiajs/react';
import { MailForm, NoMail } from '@/components/office/mail';
import type { EmailRow, Text } from '@/components/office/mail';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, Person } from '@/types/office';

type Props = {
    emails: (EmailRow & { body: string; error: string | null; attachments: Attachment[] })[];
    subject: string;
    last: number;
    to: { name: string; email: string };
    lead: (Person & { organization: string | null }) | null;
    client: Person | null;
    deal: { id: number; title: string } | null;
    out: boolean;
    canMail: boolean;
    templates: Text[];
    values: Record<string, string>;
};

export default function EmailPage({ emails, subject, last, to, lead, client, deal, out, canMail, templates, values }: Props) {
    const about: [string, string][] = [
        ...(deal ? ([[deal.title, `/office/deals/${deal.id}`]] as [string, string][]) : []),
        ...(client ? ([[client.name, `/office/clients/${client.id}`]] as [string, string][]) : lead ? ([[lead.organization || lead.name, `/office/leads/${lead.id}`]] as [string, string][]) : []),
    ];

    return (
        <>
            <PageHeader title={subject} subtitle={`${to.name}, ${to.email}`} icon="EnvelopeSimple" back="/office/crm/emails">
                {emails.at(-1)?.from_client && <ActionButton href={`/office/crm/emails/${last}/unread`}>{t('Mark as unread')}</ActionButton>}
                {about.map(([name, url]) => <Link key={url} href={url} className="btn-outline max-w-64"><span className="truncate">{name}</span></Link>)}
            </PageHeader>
            <SalesNav />
            <div className="grid max-w-4xl gap-5">
                <ol className="grid gap-4">
                    {emails.map((e) => (
                        <li key={e.id} className={cn('w-full max-w-[92%] min-w-0 rounded-2xl border p-4', e.from_client ? 'border-(--o-border) bg-white' : 'justify-self-end border-transparent bg-[#e6f3fb]')}>
                            <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-(--o-muted)">
                                <strong className="text-sm font-semibold text-(--o-text)">{e.from_client ? e.name : (e.by ?? t('By itself'))}</strong> {formatDateTime(e.at)}
                                {e.automatic && ` · ${t('sent by a sequence')}`}
                                {e.status === 'failed' && <Status value="failed" />}
                            </p>
                            <p className="mt-2 break-words whitespace-pre-line">{e.body}</p>
                            {e.attachments.length > 0 && <p className="mt-3 flex flex-wrap gap-3 text-sm"><FileLinks files={e.attachments} /></p>}
                            {e.error && <p className="mt-3 flex flex-wrap items-center gap-3 text-sm text-(--o-danger)">{e.error} {!e.automatic && !e.from_client && canMail && <ActionButton href={`/office/crm/emails/${e.id}/again`} icon="PaperPlaneTilt">{t('Send again')}</ActionButton>}</p>}
                        </li>
                    ))}
                </ol>
                <Panel title={t('Answer')} icon="PenNib">
                    {out && <p className="mb-4 text-(--o-muted)">{t('This person does not want mailings. An answer by hand is fine.')}</p>}
                    {canMail ? <MailForm url={`/office/crm/emails/${last}/answer`} templates={templates} values={values} submit="Send answer" /> : <NoMail />}
                </Panel>
            </div>
        </>
    );
}
