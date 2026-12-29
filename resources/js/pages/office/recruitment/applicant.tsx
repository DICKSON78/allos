import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { ProfileView } from '@/components/office/applicant-profile';
import type { ApplicantProfile } from '@/components/office/applicant-profile';
import { Facts } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import { CandidateLink, RecruitmentNav, linkClass } from '@/components/office/recruitment';
import { ActionButton, Empty, FileLinks, Modal, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment, Option } from '@/types/office';

type Props = {
    applicant: { id: number; name: string; email: string; phone: string; created_at: string; email_verified_at: string | null; blocked_at: string | null; job_alerts: boolean; cv: Attachment | null; profile: ApplicantProfile };
    applications: { id: number; status: string; created_at: string; vacancy: string }[];
    vacancies: Option[];
    canMail: boolean;
};

export default function ApplicantPage({ applicant: a, applications, vacancies, canMail }: Props) {
    const url = `/office/applicants/${a.id}`;

    return (
        <>
            <PageHeader title={a.name} subtitle={a.profile.headline ?? t('Applicant')} icon="User" back="/office/applicants" badge={a.blocked_at ? <Status value="blocked" /> : undefined}>
                {!a.blocked_at && <ActionButton href={`${url}/link`} icon="Key" confirm={t('Make a link for a new password? Make sure first that it is really :name who asks.', { name: a.name })}>{t('Password link')}</ActionButton>}
                <ActionButton href={`${url}/block`} icon="LockSimple" confirm={a.blocked_at ? undefined : t('Block this account? The person cannot sign in, and applications stay.')}>{a.blocked_at ? t('Open again') : t('Block')}</ActionButton>
                <ActionButton href={url} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this account with the profile, the CV and all applications? Only applications that led to a job stay.')} />
                {canMail && !a.blocked_at && vacancies.length > 0 && (
                    <FormDialog trigger={t('Invite to apply')} icon="PaperPlaneTilt" small title={t('Invite to apply')} subtitle={a.email} fields={[{ name: 'vacancy_id', label: 'Vacancy', type: 'select', options: vacancies, required: true }, { name: 'message', label: 'Message', type: 'textarea', rows: 4 }]} action={`${url}/invite`} submit="Send" />
                )}
            </PageHeader>
            <RecruitmentNav />
            <LinkDialog />
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <Panel title={t('Profile')} icon="IdentificationCard"><ProfileView profile={a.profile} /></Panel>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Details')} icon="Info">
                        <Facts
                            rows={[
                                ['Email', <a key="e" href={`mailto:${a.email}`} className={`break-all ${linkClass}`}>{a.email}</a>],
                                ['Address confirmed', a.email_verified_at ? formatDate(a.email_verified_at) : t('No')],
                                ['Phone', <a key="p" href={`tel:${a.phone.replaceAll(' ', '')}`} className={linkClass}>{a.phone}</a>],
                                ['CV', a.cv && <FileLinks files={[a.cv]} />],
                                ['News about jobs', a.job_alerts ? t('Yes') : t('No')],
                                ['Since', formatDate(a.created_at)],
                            ]}
                        />
                    </Panel>
                    <Panel title={t('Applications')} icon="Briefcase">
                        {applications.length === 0 && <Empty icon="Briefcase" message={t('No applications yet.')} />}
                        <ul className="divide-y divide-(--o-border)">
                            {applications.map((x) => (
                                <li key={x.id} className="flex items-center justify-between gap-3 py-2.5">
                                    <CandidateLink id={x.id}>{x.vacancy}<span className="block text-xs font-normal text-(--o-muted)">{formatDate(x.created_at)}</span></CandidateLink>
                                    <Status value={x.status} />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                </div>
            </div>
        </>
    );
}

/** The link is shown once, right after it was made. */
function LinkDialog() {
    const [link, setLink] = useState<string | null>(null);

    useEffect(() => router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;

        if (flash?.link) {
            setLink(flash.link as string);
        }
    }), []);

    return (
        <Modal open={!!link} onClose={() => setLink(null)} title={t('Link for a new password')} subtitle={t('Send it to the person yourself. It works once and for 24 hours, and is shown only now.')}>
            <p className="rounded-xl bg-(--o-tint) px-3.5 py-3 text-sm break-all select-all">{link}</p>
            <div className="modal-footer">
                <button type="button" className="btn-primary" onClick={() => void navigator.clipboard.writeText(link!).then(() => toast.success(t('Copied.')))}><Icon name="Copy" size={16} /> {t('Copy')}</button>
            </div>
        </Modal>
    );
}
