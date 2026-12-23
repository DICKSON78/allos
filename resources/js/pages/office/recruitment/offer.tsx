import { usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { CandidateLink, RecruitmentNav, linkClass, offerFields } from '@/components/office/recruitment';
import { ActionButton, DecideButtons, Decision, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Option, Person } from '@/types/office';

type Props = {
    offer: {
        id: number;
        number: string;
        status: string;
        display_status: string;
        user_id: number;
        user: Person;
        job_title: string;
        department_id: number | null;
        department: Person | null;
        contract_type: string;
        salary: number;
        starts_on: string;
        ends_on: string | null;
        probation_months: number;
        place: string | null;
        benefits: string | null;
        terms: string | null;
        valid_until: string;
        sent_at: string | null;
        viewed_at: string | null;
        decided_at: string | null;
        decided_name: string | null;
        decision_note: string | null;
        approvals: Approval[];
        approval_steps: ApprovalStep[];
        candidate: { id: number; name: string; email: string; status: string };
        vacancy: string;
        link: string | null;
    };
    canMail: boolean;
    contracts: string[];
    departments: Option[];
};

export default function OfferPage({ offer: o, canMail, contracts, departments }: Props) {
    const { user, can } = usePage().props.auth;
    const url = `/office/offers/${o.id}`;
    const manage = can.includes('careers.manage');
    const draft = o.status === 'draft' || o.status === 'rejected';
    const ready = o.status === 'approved' || o.status === 'sent';
    const late = o.valid_until < isoDate();

    return (
        <>
            <PageHeader title={o.number} subtitle={`${o.job_title} · ${o.candidate.name}`} icon="FileText" back={manage ? `/office/candidates/${o.candidate.id}` : '/office/offers'} badge={<Status value={o.display_status} />}>
                <a href={`${url}/pdf`} className="btn-outline btn-xs"><Icon name="DownloadSimple" size={14} /> PDF</a>
                {o.status === 'pending' && can.includes('payroll.approve') && o.user_id !== user.id && <DecideButtons item={`offer:${o.id}`} href={`${url}/decide`} />}
                {manage && draft && (
                    <>
                        <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this offer?')} />
                        <FormDialog
                            trigger={t('Edit')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            wide
                            title={t('Edit offer')}
                            fields={offerFields(contracts, departments)}
                            initial={{ job_title: o.job_title, department_id: o.department_id, contract_type: o.contract_type, salary: o.salary, starts_on: o.starts_on, ends_on: o.ends_on, probation_months: o.probation_months, place: o.place, valid_until: o.valid_until, benefits: o.benefits, terms: o.terms }}
                            action={url}
                            method="put"
                        />
                    </>
                )}
                {manage && o.status === 'draft' && <ActionButton href={`${url}/submit`} icon="PaperPlaneTilt" variant="primary">{t('Ask for approval')}</ActionButton>}
                {manage && ready && <FormDialog trigger={t('More time')} icon="Clock" small variant="outline" title={t('Give more time')} fields={[{ name: 'valid_until', label: 'Answer by', type: 'date', min: isoDate(), required: true }]} initial={{ valid_until: isoDate(7) }} action={`${url}/extend`} />}
                {manage && ['pending', 'approved', 'sent', 'accepted'].includes(o.status) && o.candidate.status !== 'hired' && (
                    <FormDialog trigger={t('Withdraw')} icon="ArrowUUpLeft" small variant="outline" title={t('Withdraw this offer')} subtitle={t('The candidate can no longer open or accept it.')} fields={[{ name: 'note', label: 'Why?', type: 'textarea', rows: 2 }]} action={`${url}/withdraw`} submit="Withdraw" />
                )}
                {manage && o.status === 'approved' && !late && <ActionButton href={`${url}/send`} icon="Check" confirm={t('Open this offer for the candidate? You get a link to share.')}>{t('Mark as sent')}</ActionButton>}
                {manage && ready && !late && canMail && (
                    <FormDialog
                        trigger={t('Email to candidate')}
                        icon="EnvelopeSimple"
                        small
                        variant={o.status === 'approved' ? 'primary' : 'outline'}
                        title={t('Email the offer')}
                        subtitle={t('To :email, with the PDF and a button to read and sign it online.', { email: o.candidate.email })}
                        fields={[{ name: 'message', label: 'Message', type: 'textarea', rows: 7, required: true }]}
                        initial={{ message: t('Dear :name,\n\nWe are happy to offer you the position of :job. The full offer is attached, and you can read and sign it online until :date.\n\nIf you have questions, please answer this email.', { name: o.candidate.name, job: o.job_title, date: formatDate(o.valid_until) }) }}
                        action={`${url}/email`}
                        submit="Send"
                    />
                )}
                {manage && o.status === 'sent' && (
                    <>
                        <Answer accept={false} url={url} />
                        <Answer accept url={url} />
                    </>
                )}
            </PageHeader>
            <RecruitmentNav />
            {o.link && o.status === 'sent' && (
                <div className="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-(--o-tint) px-4 py-3">
                    <Icon name="Globe" size={18} />
                    <span className="min-w-0 flex-1">{t('The candidate reads and signs it here:')} <a href={o.link} target="_blank" rel="noopener" className={`${linkClass} break-all`}>{o.link}</a></span>
                    <button type="button" className="btn-outline btn-xs" onClick={() => void navigator.clipboard.writeText(o.link!).then(() => toast.success(t('Link copied.')))}><Icon name="Copy" size={14} /> {t('Copy link')}</button>
                </div>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_340px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('What we offer')} icon="Briefcase">
                        <Facts
                            rows={[
                                ['Job title', o.job_title],
                                ['Department', o.department?.name],
                                ['Contract', label(o.contract_type)],
                                ['Basic salary a month', formatMoney(o.salary, 'TZS')],
                                ['First day', formatDate(o.starts_on)],
                                ...(o.ends_on ? ([['Last day', formatDate(o.ends_on)]] as [string, string][]) : []),
                                ['Probation', o.probation_months ? t(':count months', { count: o.probation_months }) : t('None')],
                                ['Place of work', o.place],
                            ]}
                        />
                    </Panel>
                    {[
                        [t('Benefits'), o.benefits],
                        [t('Terms'), o.terms],
                    ].map(([name, text]) => text && (
                        <Panel key={name} title={name!} icon="ClipboardText"><p className="break-words whitespace-pre-line">{text}</p></Panel>
                    ))}
                </div>
                <Panel title={t('Progress')} icon="Clock">
                    <Facts
                        rows={[
                            ['Candidate', manage ? <CandidateLink key="c" id={o.candidate.id}>{o.candidate.name}</CandidateLink> : o.candidate.name],
                            ['Vacancy', o.vacancy],
                            ['Prepared by', o.user.name],
                            ...o.approvals.map((a): [string, string] => [a.decision === 'approved' ? 'Approved by' : 'Not approved by', a.decider.name]),
                            ['Answer by', formatDate(o.valid_until)],
                            ['Sent', formatDateTime(o.sent_at)],
                            ['Opened by the candidate', formatDateTime(o.viewed_at)],
                            ...(o.decided_name ? ([[label(o.status), `${o.decided_name}, ${formatDateTime(o.decided_at)}`]] as [string, string][]) : []),
                        ]}
                    />
                    {o.decision_note && <p className="mt-3 rounded-xl bg-(--o-tint) px-3 py-2 break-words">{o.decision_note}</p>}
                    {(o.status === 'pending' || o.approvals.some((a) => a.comment)) && (
                        <div className="mt-4 border-t border-(--o-border) pt-3">
                            <Decision approvals={o.approvals.filter((a) => a.comment)} steps={o.status === 'pending' ? o.approval_steps : undefined} />
                        </div>
                    )}
                </Panel>
            </div>
        </>
    );
}

/** What the candidate said by phone or on paper. */
function Answer({ accept, url }: { accept: boolean; url: string }) {
    return (
        <FormDialog
            trigger={accept ? t('Accepted') : t('Declined')}
            icon={accept ? 'Check' : 'X'}
            small
            variant={accept ? 'primary' : 'outline'}
            title={accept ? t('The candidate accepted') : t('The candidate declined')}
            subtitle={t('Use this when the answer came by phone or on paper.')}
            fields={[{ name: 'note', label: accept ? 'Notes' : 'Why?', type: 'textarea', rows: 2 }]}
            extra={{ accept }}
            action={`${url}/answer`}
        />
    );
}
