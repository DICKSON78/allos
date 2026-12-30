import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { ContractNav, contractLink } from '@/components/office/contracts';
import { FilesPanel } from '@/components/office/files-panel';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import { HoursBar, TicketTable } from '@/components/office/support';
import type { TicketRow } from '@/components/office/support';
import { ActionButton, DecideButtons, Decision, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, formatMonth, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Attachment, OfficeActivity, Person } from '@/types/office';

type Props = {
    contract: {
        id: number;
        number: string;
        title: string;
        type: string;
        status: string;
        display_status: string;
        user_id: number;
        client: Person & { email: string | null };
        project: Person | null;
        quotation: { id: number; number: string } | null;
        renewed_from: { id: number; number: string } | null;
        renewal_contract: { id: number; number: string } | null;
        plan: { id: number; title: string; active: boolean; next_on: string; repeats: string } | null;
        owner_id: number | null;
        owner: Person | null;
        user: Person | null;
        text: string | null;
        on_paper: boolean;
        currency: string;
        value: number;
        starts_on: string;
        ends_on: string | null;
        notice_days: number;
        notice_day: string | null;
        renewal: string;
        renewal_months: number | null;
        included_minutes: number;
        carry_over: boolean;
        extra_rate: number;
        sla_policy: Person | null;
        answer_by: string | null;
        sent_at: string | null;
        viewed_at: string | null;
        decided_at: string | null;
        decided_name: string | null;
        decided_position: string | null;
        decision_note: string | null;
        strokes: number[][] | null;
        terminated_at: string | null;
        end_reason: string | null;
        approvals: Approval[];
        approval_steps: ApprovalStep[];
        attachments: Attachment[];
        link: string | null;
    };
    activities: OfficeActivity[];
    canMail: boolean;
    hours: { month: string; included: number; carried: number; used: number; extra: number }[];
    tickets: TicketRow[] | null;
    seen: string;
};

export default function ContractPage({ contract: c, activities, canMail, seen, hours, tickets }: Props) {
    const { can } = usePage().props.auth;
    const url = `/office/contracts/${c.id}`;
    const manage = can.includes('crm.manage');
    const draft = c.status === 'draft' || c.status === 'rejected';
    const ready = c.status === 'approved' || c.status === 'sent';
    const running = c.status === 'active' && (!c.ends_on || c.ends_on >= isoDate());

    return (
        <>
            <PageHeader title={c.title} subtitle={[c.number, label(c.type), c.client.name].join(' · ')} icon="Signature" back="/office/contracts" badge={<Status value={c.display_status} />}>
                {!c.on_paper && <a href={`${url}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> PDF</a>}
                {c.status === 'pending' && <DecideButtons item={`contract:${c.id}`} href={`${url}/decide`} seen={seen} />}
                {manage && draft && (
                    <>
                        <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this contract?')} />
                        <Link href={`${url}/edit`} className="btn-outline btn-xs"><Icon name="PencilSimple" size={14} /> {t('Edit')}</Link>
                    </>
                )}
                {manage && c.status === 'draft' && <ActionButton href={`${url}/submit`} icon="PaperPlaneTilt" variant="primary">{t('Ask for approval')}</ActionButton>}
                {manage && ['pending', 'approved', 'sent', 'declined'].includes(c.status) && <ActionButton href={`${url}/reopen`} icon="ArrowUUpLeft" confirm={t('Open it for changes? It has to be approved and signed again, and a link that the client has stops working.')}>{t('Change')}</ActionButton>}
                {manage && ['pending', 'approved', 'sent'].includes(c.status) && (
                    <FormDialog trigger={t('Withdraw')} icon="XCircle" small variant="outline" title={t('Withdraw this contract')} subtitle={t('The client can no longer read or sign it.')} fields={[{ name: 'note', label: 'Why?', type: 'textarea', rows: 2 }]} action={`${url}/withdraw`} submit="Withdraw" />
                )}
                {manage && c.status === 'sent' && <FormDialog trigger={t('More time')} icon="Clock" small variant="outline" title={t('Give more time')} fields={[{ name: 'answer_by', label: 'Sign by', type: 'date', min: isoDate(), required: true }]} initial={{ answer_by: isoDate(14) }} action={`${url}/extend`} />}
                {manage && c.status === 'approved' && <ActionButton href={`${url}/send`} icon="Check" confirm={t('Open this contract for the client? You get a link to share.')}>{t('Get the link')}</ActionButton>}
                {manage && ready && canMail && (
                    <FormDialog
                        trigger={t('Email to client')}
                        icon="EnvelopeSimple"
                        small
                        variant={c.status === 'approved' ? 'primary' : 'outline'}
                        title={t('Email the contract')}
                        subtitle={t('With the PDF and a button to read and sign it online.')}
                        fields={[
                            { name: 'to', label: 'To', type: 'email', required: true },
                            { name: 'message', label: 'Message', type: 'textarea', rows: 7, required: true },
                        ]}
                        initial={{ to: c.client.email, message: t('Dear :name,\n\nPlease find our contract ":title" attached. You can read and sign it online with the button below.\n\nIf you have questions, please answer this email.', { name: c.client.name, title: c.title }) }}
                        action={`${url}/email`}
                        submit="Send"
                    />
                )}
                {manage && c.status === 'sent' && (
                    <>
                        <Answer accept={false} url={url} />
                        <Answer accept url={url} />
                    </>
                )}
                {manage && running && !c.terminated_at && (
                    <FormDialog
                        trigger={t('End early')}
                        icon="XCircle"
                        small
                        variant="outline"
                        title={t('End this contract')}
                        subtitle={t('It stays in the records, and does not renew.')}
                        fields={[
                            { name: 'ends_on', label: 'Last day', type: 'date', required: true, min: c.starts_on, max: c.ends_on ?? undefined },
                            { name: 'reason', label: 'Why?', type: 'textarea', rows: 3, required: true },
                            ...(c.plan?.active ? [{ name: 'stop_invoices', label: 'Stop the recurring invoice on that day too', type: 'checkbox' as const }] : []),
                        ]}
                        initial={{ ends_on: c.ends_on, stop_invoices: true }}
                        action={`${url}/terminate`}
                    />
                )}
                {manage && c.status === 'active' && c.ends_on && !c.renewal_contract && <ActionButton href={`${url}/renew`} icon="ArrowClockwise" variant="primary" confirm={t('Prepare a new contract that starts when this one ends?')}>{t('Renew')}</ActionButton>}
            </PageHeader>
            <ContractNav />
            {c.link && <ShareLink link={c.link} text={t('The client reads and signs it here:')} />}
            {c.status === 'approved' && manage && !canMail && <p className="mb-5 rounded-2xl bg-(--o-tint) px-4 py-3">{t('It is approved. Choose "Get the link" and send it to the client yourself, because email is not set up yet.')}</p>}
            {c.terminated_at && <p className="mb-5 rounded-2xl bg-amber-50 px-4 py-3 break-words text-amber-900">{t('Ended early, with :date as the last day.', { date: formatDate(c.ends_on) })} {c.end_reason}</p>}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    {c.text !== null ? (
                        <Panel title={t('Text of the contract')} icon="FileText">
                            {c.text ? <p className="leading-relaxed break-words whitespace-pre-line">{c.text}</p> : <p className="text-(--o-muted)">{t('No text yet. Edit the contract and start from a template.')}</p>}
                        </Panel>
                    ) : (
                        <Panel title={t('Signed on paper')} icon="FileText">
                            {c.attachments.length ? <FileLinks files={c.attachments} /> : <p className="text-(--o-muted)">{t('Add the scan of the signed contract under Files.')}</p>}
                        </Panel>
                    )}
                    {tickets && c.status === 'active' && (
                        <Panel title={t('Support')} icon="Lifebuoy">
                            {hours.length > 0 && (
                                <ul className="mb-5 grid gap-4 sm:grid-cols-2">
                                    {hours.map((m) => <li key={m.month}><p className="mb-1 text-xs text-(--o-muted)">{formatMonth(m.month)}</p><HoursBar month={m} /></li>)}
                                </ul>
                            )}
                            <TicketTable short tickets={tickets} empty={t('No tickets for this contract.')} />
                        </Panel>
                    )}
                    <Panel title={t('History')} icon="Clock"><ActivityList items={activities} /></Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Details')} icon="Info" actions={manage && <Responsible {...c} url={url} />}>
                        <Facts
                            rows={([
                                ['Client', can.includes('crm.manage') ? <Link key="c" href={`/office/clients/${c.client.id}`} className={contractLink}>{c.client.name}</Link> : c.client.name],
                                c.project && ['Project', c.project.name],
                                c.quotation && ['Quotation', manage ? <Link key="q" href={`/office/quotations/${c.quotation.id}`} className={contractLink}>{c.quotation.number}</Link> : c.quotation.number],
                                [c.type === 'retainer' ? 'Price of each month' : 'Value', c.value ? formatMoney(c.value, c.currency) : null],
                                ['First day', formatDate(c.starts_on)],
                                ['Last day', c.ends_on ? formatDate(c.ends_on) : t('Open')],
                                ['Notice', t(':count days', { count: c.notice_days })],
                                c.notice_day && !c.terminated_at && ['Last day of notice', formatDate(c.notice_day)],
                                ['Renewal', { none: t('Ends for good'), manual: t('New contract'), automatic: t('By itself, :count months', { count: c.renewal_months ?? 0 }) }[c.renewal]],
                                c.included_minutes > 0 && ['Support each month', t(':count hours', { count: c.included_minutes / 60 })],
                                c.extra_rate > 0 && ['Each hour above that', formatMoney(c.extra_rate, c.currency)],
                                c.sla_policy && ['Answer times', c.sla_policy.name],
                                ['Responsible', c.owner?.name],
                                c.renewed_from && ['Follows', <Link key="f" href={`/office/contracts/${c.renewed_from.id}`} className={contractLink}>{c.renewed_from.number}</Link>],
                                c.renewal_contract && ['Followed by', <Link key="n" href={`/office/contracts/${c.renewal_contract.id}`} className={contractLink}>{c.renewal_contract.number}</Link>],
                            ] as ([string, ReactNode] | false | null)[]).filter((r) => !!r)}
                        />
                    </Panel>
                    <Panel title={t('Progress')} icon="PenNib">
                        <Facts
                            rows={[
                                ['Prepared by', c.user?.name],
                                ...c.approvals.map((a): [string, string] => [a.decision === 'approved' ? 'Approved by' : 'Not approved by', a.decider.name]),
                                ...(c.on_paper ? [] : ([['Sent', formatDateTime(c.sent_at)], ['Opened by the client', formatDateTime(c.viewed_at)]] as [string, string][])),
                                ...(c.status === 'sent' ? ([['Sign by', formatDate(c.answer_by)]] as [string, string][]) : []),
                            ]}
                        />
                        {(c.status === 'pending' || c.approvals.some((a) => a.comment)) && <div className="mt-4 border-t border-(--o-border) pt-3"><Decision approvals={c.approvals.filter((a) => a.comment)} steps={c.status === 'pending' ? c.approval_steps : undefined} /></div>}
                        {c.status === 'active' && c.decided_at && !c.on_paper && (
                            <div className="mt-4 border-t border-(--o-border) pt-4">
                                <SignatureView signature={{ id: c.id, purpose: 'accept', name: [c.decided_name, c.decided_position].filter(Boolean).join(', '), strokes: c.strokes, created_at: c.decided_at }} title={t('Signed for the client by')} />
                            </div>
                        )}
                        {c.status === 'declined' && <p className="mt-3">{t('Declined by :name on :date', { name: c.decided_name ?? '', date: formatDateTime(c.decided_at) })}</p>}
                        {c.decision_note && <p className="mt-3 rounded-xl bg-(--o-tint) px-3 py-2 break-words">{c.decision_note}</p>}
                    </Panel>
                    {c.status === 'active' && can.includes('finance.manage') && (
                        <Panel title={t('Recurring invoice')} icon="ArrowClockwise">
                            {c.plan ? (
                                <p>
                                    <Link href={`/office/recurring-invoices/${c.plan.id}/edit`} className={contractLink}>{c.plan.title}</Link>
                                    <span className="block text-xs text-(--o-muted)">{c.plan.active ? t(':often, next on :date', { often: label(c.plan.repeats), date: formatDate(c.plan.next_on) }) : t('Paused')}</span>
                                </p>
                            ) : running ? (
                                <Link href={`/office/recurring-invoices/create?contract=${c.id}`} className="btn-outline btn-xs"><Icon name="Plus" size={14} /> {t('Make a plan')}</Link>
                            ) : <p className="text-(--o-muted)">{t('None.')}</p>}
                        </Panel>
                    )}
                    {manage ? <FilesPanel files={c.attachments} action={`${url}/files`} /> : !c.on_paper && c.attachments.length > 0 && <Panel title={t('Files')} icon="Paperclip"><FileLinks files={c.attachments} /></Panel>}
                </div>
            </div>
        </>
    );
}

function Responsible({ owner_id, url }: { owner_id: number | null; url: string }) {
    const users = usePage<{ users: { id: number; name: string }[] }>().props.users;

    return <FormDialog triggerTitle={t('Change who is responsible')} icon="UserSwitch" small variant="outline" title={t('Who is responsible?')} fields={[{ name: 'owner_id', label: 'Responsible', type: 'select', options: users, none: 'Everybody in sales' }]} initial={{ owner_id }} action={`${url}/assign`} />;
}

/** What the client did by phone or on paper. */
function Answer({ accept, url }: { accept: boolean; url: string }) {
    return (
        <FormDialog
            trigger={accept ? t('Signed on paper') : t('Declined')}
            icon={accept ? 'Check' : 'X'}
            small
            variant="outline"
            title={accept ? t('The client signed on paper') : t('The client declined')}
            fields={[
                { name: 'name', label: accept ? 'Who signed for the client?' : 'Who answered?', required: true },
                ...(accept ? [{ name: 'position', label: 'Position' }, { name: 'file', label: 'Scan of the signed contract', type: 'file' as const, required: true }] : []),
                { name: 'note', label: accept ? 'Notes' : 'Why?', type: 'textarea', rows: 2 },
            ]}
            extra={{ accept: accept ? 1 : 0 }}
            action={`${url}/answer`}
        />
    );
}

export function ShareLink({ link, text }: { link: string; text: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <div className="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-(--o-tint) px-4 py-3">
            <Icon name="Globe" size={18} />
            <span className="min-w-0 flex-1">{text} <a href={link} target="_blank" rel="noopener" className={`${contractLink} break-all`}>{link}</a></span>
            <button type="button" className="btn-outline btn-xs" onClick={() => void navigator.clipboard.writeText(link).then(() => { setCopied(true); toast.success(t('Link copied.')); })}><Icon name={copied ? 'Check' : 'Copy'} size={14} /> {t('Copy link')}</button>
        </div>
    );
}
