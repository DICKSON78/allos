import { useForm, usePage } from '@inertiajs/react';
import { DialogForm, FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { SupportNav } from '@/components/office/support';
import { ActionButton, Empty, PageHeader, Panel } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { ShareLink } from '../contracts/show';

type Policy = { id: number; name: string; is_default: boolean; times: Record<string, [number, number]>; contracts_count: number };
type Props = {
    settings: Record<string, string | null>;
    hasPassword: boolean;
    mailbox: { at: string; error: string | null } | null;
    canMail: boolean;
    policies: Policy[];
    priorities: string[];
    replies: { id: number; title: string; body: string }[];
    form: string;
};

const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const replyFields: FieldDef[] = [
    { name: 'title', label: 'Title', required: true },
    { name: 'body', label: 'Text', type: 'textarea', rows: 8, required: true, hint: ':name becomes the name of the client, and :number the number of the ticket.' },
];

export default function SupportSettings(p: Props) {
    const { auth, errors } = usePage().props;
    const s = p.settings;
    const on = s.mailbox_on === '1';
    const policyFields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true },
        ...p.priorities.flatMap((x): FieldDef[] => [
            { name: `${x}_answer`, label: `${label(x)}: hours to the first answer`, type: 'number', step: '0.25', min: '0.25', required: true, half: true },
            { name: `${x}_solution`, label: `${label(x)}: hours to the solution`, type: 'number', step: '0.25', min: '0.25', required: true, half: true },
        ]),
    ];
    const values = (x: Policy) => ({ name: x.name, ...Object.fromEntries(p.priorities.flatMap((k) => [[`${k}_answer`, x.times[k][0] / 60], [`${k}_solution`, x.times[k][1] / 60]])) });
    const standard = p.policies.find((x) => x.is_default) ?? p.policies[0];

    return (
        <>
            <PageHeader title={t('Support settings')} subtitle={t('Hours, promises, ready answers and the mailbox')} icon="GearSix" />
            <SupportNav />
            <ShareLink link={p.form} text={t('Clients open a ticket here:')} />
            <div className="grid items-start gap-5 *:min-w-0 xl:grid-cols-2">
                <Hours settings={s} />
                {auth.can.includes('settings.manage') && (
                    <Panel title={t('Mailbox')} icon="EnvelopeSimple" actions={s.imap_host && <ActionButton href="/office/support/settings/mailbox/test" icon="Plugs">{t('Test')}</ActionButton>}>
                        <p className="mb-4 text-(--o-muted)">{t('Emails to this address become tickets, and answers of clients go to the ticket they belong to. It is read every minute.')}</p>
                        {on && p.mailbox && <p className={`mb-4 rounded-xl px-3 py-2 break-words ${p.mailbox.error ? 'bg-red-50 text-red-800' : 'bg-(--o-tint)'}`}>{p.mailbox.error ? t('Could not be read: :error', { error: p.mailbox.error }) : t('Read on :date', { date: formatDateTime(p.mailbox.at) })}</p>}
                        {!p.canMail && <p className="mb-4 rounded-xl bg-amber-50 px-3 py-2 text-amber-900">{t('Outgoing email is not set up yet, so clients get no answers by email. Do that under Settings.')}</p>}
                        {errors.mailbox && <p role="alert" className="mb-4 break-words text-(--o-danger)">{errors.mailbox}</p>}
                        <DialogForm
                            key={String(p.hasPassword)}
                            fields={[
                                { name: 'support_email', label: 'Address of support', type: 'email', required: true, placeholder: 'support@allos.co.tz' },
                                { name: 'imap_host', label: 'Server (IMAP)', required: true, placeholder: 'mail.allos.co.tz', half: true },
                                { name: 'imap_port', label: 'Port', type: 'number', required: true, half: true, hint: 'Usually 993.' },
                                { name: 'imap_username', label: 'Username', required: true, half: true, hint: 'Mostly the whole address.' },
                                { name: 'imap_password', label: 'Password', type: 'password', half: true, hint: p.hasPassword ? 'Leave empty to keep the saved one.' : undefined },
                                { name: 'imap_folder', label: 'Folder', required: true, half: true },
                                { name: 'mailbox_on', label: 'Read this mailbox', type: 'checkbox', hint: 'Unread emails from the day it is turned on become tickets.' },
                            ]}
                            initial={{ ...s, mailbox_on: on }}
                            action="/office/support/settings/mailbox"
                            method="put"
                            onDone={() => {}}
                        />
                    </Panel>
                )}
                <Panel title={t('What we promise')} icon="Timer" actions={<FormDialog trigger={t('Add')} icon="Plus" small variant="outline" wide title={t('Add answer times')} subtitle={t('For clients who pay for faster help. Choose them in the contract.')} fields={policyFields} initial={{ ...values(standard), name: '' }} action="/office/support/settings/policies" />}>
                    <p className="mb-4 text-(--o-muted)">{t('Working hours to the first answer and to the solution.')}</p>
                    {p.policies.map((x) => (
                        <div key={x.id} className="border-t border-(--o-border) py-4 first-of-type:border-0 first-of-type:pt-0">
                            <div className="mb-2 flex items-center justify-between gap-3">
                                <p className="font-medium">{x.name} <span className="font-normal text-(--o-muted)">{x.is_default ? t('for everybody without another contract') : t(':n contracts', { n: x.contracts_count })}</span></p>
                                <span className="inline-flex shrink-0 gap-1.5">
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} wide title={t('Edit answer times')} fields={policyFields} initial={values(x)} action={`/office/support/settings/policies/${x.id}`} method="put" />
                                    {!x.is_default && x.contracts_count === 0 && <ActionButton href={`/office/support/settings/policies/${x.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete these times?')} />}
                                </span>
                            </div>
                            <table className="w-full tabular-nums">
                                <thead><tr className="text-left text-xs text-(--o-muted)"><th className="py-1 font-normal">{t('Priority')}</th><th className="text-right font-normal">{t('Answer')}</th><th className="text-right font-normal">{t('Solution')}</th></tr></thead>
                                <tbody>{p.priorities.map((k) => <tr key={k}><td className="py-1">{label(k)}</td><td className="text-right">{x.times[k][0] / 60} h</td><td className="text-right">{x.times[k][1] / 60} h</td></tr>)}</tbody>
                            </table>
                        </div>
                    ))}
                </Panel>
                <Panel title={t('Ready answers')} icon="ChatCircleText" actions={<FormDialog trigger={t('Add')} icon="Plus" small variant="outline" title={t('Add an answer')} fields={replyFields} action="/office/support/settings/replies" />}>
                    {p.replies.length === 0 && <Empty icon="ChatCircleText" message={t('No ready answers.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {p.replies.map((r) => (
                            <li key={r.id} className="flex items-start justify-between gap-3 py-3">
                                <span className="min-w-0"><span className="font-medium">{r.title}</span><span className="line-clamp-2 text-(--o-muted)">{r.body}</span></span>
                                <span className="inline-flex shrink-0 gap-1.5">
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit answer')} fields={replyFields} initial={{ title: r.title, body: r.body }} action={`/office/support/settings/replies/${r.id}`} method="put" />
                                    <ActionButton href={`/office/support/settings/replies/${r.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this answer?')} />
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </>
    );
}

function Hours({ settings: s }: { settings: Props['settings'] }) {
    const form = useForm({ support_from: s.support_from ?? '', support_until: s.support_until ?? '', support_days: (s.support_days ?? '').split(',').filter(Boolean).map(Number), support_close_days: s.support_close_days ?? '' });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <Panel title={t('Working hours')} icon="Clock">
            <p className="mb-4 text-(--o-muted)">{t('Promised times only count in these hours. Public holidays from Attendance are left out.')}</p>
            <form onSubmit={(e) => { e.preventDefault(); form.put('/office/support/settings/hours', { preserveScroll: true }); }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <label><span className="form-label block">{t('From')}</span><input type="time" required className="form-input" value={data.support_from} onChange={(e) => setData('support_from', e.target.value)} /></label>
                    <label><span className="form-label block">{t('Until')}</span><input type="time" required className="form-input" value={data.support_until} onChange={(e) => setData('support_until', e.target.value)} /></label>
                </div>
                <fieldset className="mt-4 flex flex-wrap gap-x-5 gap-y-2">
                    <legend className="form-label">{t('Days')}</legend>
                    {days.map((d, i) => <label key={d} className="flex items-center gap-2"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={data.support_days.includes(i + 1)} onChange={(e) => setData('support_days', e.target.checked ? [...data.support_days, i + 1] : data.support_days.filter((x) => x !== i + 1))} /> {t(d)}</label>)}
                </fieldset>
                <label className="mt-4 block"><span className="form-label block">{t('Close solved tickets after this many working days')}</span><input type="number" min={1} max={60} required className="form-input max-w-32" value={data.support_close_days} onChange={(e) => setData('support_close_days', e.target.value)} /></label>
                {Object.values(errors).map((e) => <p key={e} role="alert" className="mt-2 text-xs text-(--o-danger)">{e}</p>)}
                <div className="modal-footer"><button type="submit" className="btn-primary" disabled={form.processing}>{t('Save')}</button></div>
            </form>
        </Panel>
    );
}
