import { Link, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { FormDialog } from '@/components/office/form';
import { SalesNav } from '@/components/office/sales';
import type { QuoteSummary } from '@/components/office/sales';
import { SignatureView } from '@/components/office/signature';
import { ActionButton, DataTable, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { OfficeActivity, Person } from '@/types/office';

type Props = {
    quotation: QuoteSummary & {
        status: string;
        to_name: string;
        to_email: string | null;
        valid_until: string;
        discount_basis_points: number;
        tax_basis_points: number;
        subtotal: number;
        discount: number;
        tax: number;
        intro: string | null;
        terms: string | null;
        items: { id: number; description: string; quantity: number; unit_price: number }[];
        lead: { id: number; name: string; organization: string | null } | null;
        client_id: number | null;
        client: Person | null;
        project: Person | null;
        creator: Person | null;
        revised_from: { id: number; number: string } | null;
        sent_at: string | null;
        viewed_at: string | null;
        decided_at: string | null;
        decided_name: string | null;
        decision_note: string | null;
        strokes: number[][] | null;
        link: string | null;
        uninvoiced: number;
        net: number;
    };
    invoices: { id: number; number: string; currency: string; total: number; display_status: string }[];
    activities: OfficeActivity[];
    newer: { id: number; number: string } | null;
    canProject: boolean;
};

const right = 'text-right tabular-nums whitespace-nowrap';

export default function QuotationPage({ quotation: q, invoices, activities, newer, canProject }: Props) {
    const { can } = usePage().props.auth;
    const url = `/office/quotations/${q.id}`;
    const money = (n: number) => formatMoney(n, q.currency);
    const draft = q.status === 'draft';
    const left = q.net ? Math.floor((q.uninvoiced / q.net) * 10000) / 100 : 0;
    const link = 'font-medium text-(--o-primary-dark) hover:underline';
    const facts: [string, React.ReactNode][] = [
        ['Lead', q.lead ? <Link href={`/office/leads/${q.lead.id}`} className={link}>{q.lead.organization || q.lead.name}</Link> : '–'],
        ['Client', q.client ? <Link href={`/office/clients/${q.client.id}`} className={link}>{q.client.name}</Link> : t('Not a client yet')],
        ['Project', q.project ? <Link href={`/office/projects/${q.project.id}`} className={link}>{q.project.name}</Link> : '–'],
        ['Issued', formatDate(q.issued_on)],
        ['Valid until', formatDate(q.valid_until)],
        ['Prepared by', q.creator?.name ?? '–'],
        ['Sent', formatDateTime(q.sent_at)],
        ['Opened by the client', formatDateTime(q.viewed_at)],
        ...(q.revised_from ? ([['Earlier version', <Link key="r" href={`/office/quotations/${q.revised_from.id}`} className={link}>{q.revised_from.number}</Link>]] as [string, React.ReactNode][]) : []),
    ];

    return (
        <>
            <PageHeader title={q.number} subtitle={`${q.title} · ${q.to_name}`} icon="FileText" back="/office/quotations" badge={<Status value={q.display_status} />}>
                <a href={`${url}/pdf`} className="btn-outline btn-xs">
                    <Icon name="DownloadSimple" size={14} /> PDF
                </a>
                {draft && (
                    <>
                        <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this draft?')} />
                        <Link href={`${url}/edit`} className="btn-outline btn-xs">
                            <Icon name="PencilSimple" size={14} /> {t('Edit')}
                        </Link>
                        <ActionButton href={`${url}/send`} icon="Check" confirm={t('Mark this quotation as sent? You get a link for the client, and it can no longer be edited.')}>
                            {t('Mark as sent')}
                        </ActionButton>
                    </>
                )}
                {(draft || q.display_status === 'sent') && (
                    <FormDialog
                        trigger={t('Email to client')}
                        icon="EnvelopeSimple"
                        small
                        variant={draft ? 'primary' : 'outline'}
                        title={t('Email quotation')}
                        subtitle={t('The PDF is attached, with a button to read and accept it online.')}
                        fields={[
                            { name: 'to', label: 'To', type: 'email', required: true },
                            { name: 'message', label: 'Message', type: 'textarea', hint: 'Leave empty for a standard message.' },
                        ]}
                        initial={{ to: q.to_email ?? '' }}
                        action={`${url}/email`}
                        submit="Send"
                    />
                )}
                {(q.status === 'sent' || q.status === 'declined') && !newer && (
                    <ActionButton href={`${url}/revise`} icon="Copy">
                        {t('New version')}
                    </ActionButton>
                )}
                {q.status === 'sent' && (
                    <>
                        <Answer accept={false} url={url} name={q.lead?.name ?? q.to_name} />
                        <Answer accept url={url} name={q.lead?.name ?? q.to_name} />
                    </>
                )}
                {q.status === 'accepted' && (
                    <>
                        {q.client_id && can.includes('contracts.view') && <Link href={`/office/contracts/create?quotation=${q.id}`} className="btn-outline btn-xs"><Icon name="Signature" size={14} /> {t('Make a contract')}</Link>}
                        {canProject && !q.project && q.client_id && (
                            <FormDialog
                                trigger={t('Start project')}
                                icon="Kanban"
                                small
                                variant="outline"
                                title={t('Start project')}
                                fields={[
                                    { name: 'name', label: 'Name', required: true },
                                    { name: 'key', label: 'Short code', required: true, placeholder: 'SMS', hint: 'Up to 8 letters. Task numbers start with it.', half: true },
                                    { name: 'due_on', label: 'Due', type: 'date', half: true },
                                ]}
                                initial={{ name: q.title }}
                                extra={{ client_id: q.client_id, status: 'active', starts_on: isoDate(), quotation_id: q.id }}
                                action="/office/projects"
                            />
                        )}
                        {q.uninvoiced > 0 && (
                            <FormDialog
                                trigger={t('Create invoice')}
                                icon="Invoice"
                                small
                                title={t('Create invoice')}
                                subtitle={t(':left% is not invoiced yet. Use a smaller part for a deposit.', { left })}
                                fields={[
                                    { name: 'percent', label: 'Part of the quotation (%)', type: 'number', step: '0.01', min: '0.01', max: '100', required: true, half: true },
                                    { name: 'due_on', label: 'Due', type: 'date', required: true, half: true },
                                ]}
                                initial={{ percent: String(left), due_on: isoDate(30) }}
                                action={`${url}/invoice`}
                            />
                        )}
                    </>
                )}
            </PageHeader>
            <SalesNav />
            {newer && (
                <p className="mb-5 flex items-center gap-2.5 rounded-2xl bg-amber-50 px-4 py-3 text-amber-900">
                    <Icon name="Info" size={18} />
                    {t('There is a newer version:')}{' '}
                    <Link href={`/office/quotations/${newer.id}`} className="font-medium underline">{newer.number}</Link>
                </p>
            )}
            {q.link && q.status === 'sent' && (
                <div className="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-(--o-tint) px-4 py-3">
                    <Icon name="Globe" size={18} />
                    <span className="min-w-0 flex-1">
                        {t('The client reads and accepts it here:')}{' '}
                        <a href={q.link} target="_blank" rel="noopener" className={`${link} break-all`}>{q.link}</a>
                    </span>
                    <button
                        type="button"
                        className="btn-outline btn-xs"
                        onClick={() => void navigator.clipboard.writeText(q.link!).then(() => toast.success(t('Link copied.')))}
                    >
                        <Icon name="Copy" size={14} /> {t('Copy link')}
                    </button>
                </div>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_340px]">
                <div className="grid min-w-0 gap-5">
                    {q.intro && <div className="card break-words whitespace-pre-line">{q.intro}</div>}
                    <DataTable
                        rows={q.items}
                        empty={t('No items.')}
                        columns={[
                            { label: 'Description', cell: (i) => i.description },
                            { label: 'Quantity', className: right, cell: (i) => i.quantity },
                            { label: 'Unit price', className: right, cell: (i) => money(i.unit_price) },
                            { label: 'Amount', className: right, cell: (i) => money(i.quantity * i.unit_price) },
                        ]}
                    />
                    <dl className="ml-auto w-full max-w-sm space-y-2">
                        {(
                            [
                                [t('Subtotal'), money(q.subtotal)],
                                ...(q.discount ? [[`${t('Discount')} (${q.discount_basis_points / 100}%)`, `-${money(q.discount)}`]] : []),
                                [`${t('Tax')} (${q.tax_basis_points / 100}%)`, money(q.tax)],
                                [t('Total'), money(q.total)],
                            ] as [string, string][]
                        ).map(([k, v], i, all) => (
                            <div key={k} className={`flex justify-between gap-4 ${i === all.length - 1 ? 'border-t border-(--o-border) pt-2 text-base font-semibold' : ''}`}>
                                <dt>{k}</dt>
                                <dd className="tabular-nums">{v}</dd>
                            </div>
                        ))}
                    </dl>
                    {q.terms && (
                        <Panel title={t('Terms')} icon="ClipboardText">
                            <p className="break-words whitespace-pre-line">{q.terms}</p>
                        </Panel>
                    )}
                    {invoices.length > 0 && (
                        <DataTable
                            rows={invoices}
                            empty=""
                            columns={[
                                { label: 'Invoice', cell: (i) => <Link href={`/office/invoices/${i.id}`} className={link}>{i.number}</Link> },
                                { label: 'Total', className: right, cell: (i) => formatMoney(i.total, i.currency) },
                                { label: 'Status', cell: (i) => <Status value={i.display_status} /> },
                            ]}
                        />
                    )}
                </div>
                <div className="grid min-w-0 gap-5">
                    {q.decided_at && (
                        <Panel title={t('Answer of the client')} icon="Handshake">
                            {q.status === 'accepted' ? (
                                <SignatureView signature={{ id: q.id, purpose: 'accept', name: q.decided_name!, strokes: q.strokes, created_at: q.decided_at }} title={t('Accepted by')} />
                            ) : (
                                <p>{t('Declined by :name on :date', { name: q.decided_name!, date: formatDateTime(q.decided_at) })}</p>
                            )}
                            {q.decision_note && <p className="mt-3 break-words whitespace-pre-line text-(--o-muted)">{q.decision_note}</p>}
                        </Panel>
                    )}
                    <Panel title={t('Details')} icon="Info">
                        <dl className="space-y-3">
                            {facts.map(([k, v]) => (
                                <div key={k} className="flex justify-between gap-4">
                                    <dt className="text-(--o-muted)">{t(k)}</dt>
                                    <dd className="text-right font-medium">{v}</dd>
                                </div>
                            ))}
                        </dl>
                    </Panel>
                    <Panel title={t('History')} icon="Clock">
                        <ActivityList items={activities} />
                    </Panel>
                </div>
            </div>
        </>
    );
}

/** For answers the client gave by phone, email or on paper. */
function Answer({ accept, url, name }: { accept: boolean; url: string; name: string }) {
    return (
        <FormDialog
            trigger={accept ? t('Accepted') : t('Declined')}
            icon={accept ? 'Check' : 'X'}
            small
            variant={accept ? 'primary' : 'outline'}
            title={accept ? t('The client accepted') : t('The client declined')}
            subtitle={t('Use this when the client answered by phone, email or on paper.')}
            fields={[
                { name: 'name', label: 'Who answered?', required: true },
                { name: 'note', label: accept ? 'Reference, such as an order number' : 'Reason', type: 'textarea', rows: 3 },
            ]}
            initial={{ name }}
            extra={{ accept }}
            action={`${url}/decide`}
        />
    );
}
