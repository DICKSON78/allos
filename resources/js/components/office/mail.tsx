import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import { ActionButton, Empty, Modal, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate, formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/office';

export type Text = { id: number; name: string; subject: string; body: string };
export type EmailRow = { id: number; from_client: boolean; name: string; email: string; subject: string; status: string; text: string; at: string; by: string | null; unread: boolean; automatic: boolean; files: number; about: string | null };
export type Run = { id: number; name: string; status: string; reason: string | null; step: number; steps: number; next_at: string | null };
export type MailPanel = {
    emails: EmailRow[];
    people: { id: number; name: string; email: string }[];
    canMail: boolean;
    templates: Text[];
    out: boolean;
    values: Record<string, string>;
    sequences?: Option[];
    runs?: Run[];
};

const wordNames: Record<string, string> = { first_name: 'First name', name: 'Whole name', organization: 'Organization', service: 'Interested in', sender: 'Your name', company: 'Our name' };

/** The same as on the server, so the text can be read before it goes out. */
export const fillWords = (text: string, values: Record<string, string>) => text.replace(/\{([a-zA-Z_]+)(?:\|([^{}\n]{0,80}))?\}/g, (all, k: string, other?: string) => (k in wordNames ? values[k] || other || '' : all));

export const NoMail = () => {
    const may = usePage().props.auth.can.includes('settings.manage');

    return (
        <p className="mb-4 rounded-xl bg-amber-50 px-3 py-2 text-amber-900">
            {t('Outgoing email is not set up yet, so nothing can be sent.')} {may ? <Link href="/office/settings" className="font-medium underline">{t('Set it up')}</Link> : t('An administrator can do it under Settings.')}
        </p>
    );
};

/** A text with buttons that put in the name of the person, and simple signs for bold, links and lists. */
export function TextEditor({ value, onChange, rows = 10, name, error }: { value: string; onChange: (value: string) => void; rows?: number; name: string; error?: string }) {
    const area = useRef<HTMLTextAreaElement>(null);
    const put = (before: string, after = '') => {
        const el = area.current!;
        const [from, to] = [el.selectionStart, el.selectionEnd];
        onChange(value.slice(0, from) + before + value.slice(from, to) + after + value.slice(to));
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(from + before.length, to + before.length);
        });
    };
    const small = 'rounded-lg px-2 py-1 text-xs text-(--o-muted) hover:bg-(--o-tint) hover:text-(--o-primary-dark)';

    return (
        <div>
            <div className="overflow-hidden rounded-[14px] border border-(--o-input-border) bg-white focus-within:border-(--o-primary)">
                <textarea ref={area} required rows={rows} maxLength={20000} aria-label={t(name)} aria-invalid={!!error} className="block w-full resize-y px-3.5 py-3 outline-none" value={value} onChange={(e) => onChange(e.target.value)} />
                <div className="flex flex-wrap items-center gap-0.5 border-t border-(--o-border) px-1.5 py-1">
                    <button type="button" className={small} title={t('Bold')} aria-label={t('Bold')} onClick={() => put('**', '**')}><Icon name="TextB" size={14} /></button>
                    <button type="button" className={small} title={t('Link')} aria-label={t('Link')} onClick={() => put('[', '](https://)')}><Icon name="LinkSimple" size={14} /></button>
                    <button type="button" className={small} title={t('List')} aria-label={t('List')} onClick={() => put('\n- ')}><Icon name="ListBullets" size={14} /></button>
                    <span className="mx-1 h-4 w-px bg-(--o-border)" />
                    {Object.entries(wordNames).map(([k, n]) => <button key={k} type="button" className={small} title={`{${k}}`} onClick={() => put(k === 'first_name' ? '{first_name|Sir or Madam}' : `{${k}}`)}>{t(n)}</button>)}
                </div>
            </div>
            {error && <p role="alert" className="mt-1 text-xs text-(--o-danger)">{error}</p>}
        </div>
    );
}

const TemplateChoice = ({ templates, onChoose }: { templates: Text[]; onChoose: (x: Text) => void }) =>
    templates.length > 0 && (
        <select className="form-select" aria-label={t('Start from a ready text')} value="" onChange={(e) => onChoose(templates.find((x) => String(x.id) === e.target.value)!)}>
            <option value="">{t('Start from a ready text')}</option>
            {templates.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
    );

/** Writes one email. Without people it is an answer in a conversation. */
export function MailForm({ url, people, templates, values, onDone, submit = 'Send' }: { url: string; people?: MailPanel['people']; templates: Text[]; values: Record<string, string>; onDone?: () => void; submit?: string }) {
    const form = useForm<{ contact_id: number; subject: string; body: string; files: File[] }>({ contact_id: people?.[0]?.id ?? 0, subject: '', body: '', files: [] });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const to = people?.find((p) => p.id === data.contact_id);
    const known = to ? { ...values, name: to.name, first_name: to.name.split(' ')[0] } : values;
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: () => { form.reset(); onDone?.(); } });
    };

    return (
        <form onSubmit={send} className="grid gap-4">
            {people && people.length > 0 && (
                <label>
                    <span className="form-label block">{t('To')}</span>
                    <select className="form-select" value={data.contact_id} onChange={(e) => setData('contact_id', Number(e.target.value))}>
                        {people.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.email})</option>)}
                    </select>
                    {errors.contact_id && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{errors.contact_id}</span>}
                </label>
            )}
            {/* Filled in straight away, so what is sent is what was read. */}
            <TemplateChoice templates={templates} onChoose={(x) => setData({ ...data, subject: fillWords(x.subject, known), body: fillWords(x.body, known) })} />
            {people && (
                <label>
                    <span className="form-label block">{t('Subject')} <span className="text-(--o-danger)">*</span></span>
                    <input className="form-input" required maxLength={200} value={data.subject} onChange={(e) => setData('subject', e.target.value)} />
                    {errors.subject && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{errors.subject}</span>}
                </label>
            )}
            <TextEditor name="Text" value={data.body} onChange={(v) => setData('body', v)} error={errors.body} rows={people ? 10 : 7} />
            <div>
                <label className="btn-outline btn-xs cursor-pointer">
                    <Icon name="Paperclip" size={14} /> {t('Add files')}
                    <input type="file" multiple className="sr-only" onChange={(e) => { setData('files', [...data.files, ...(e.target.files ?? [])]); e.target.value = ''; }} />
                </label>
                {data.files.map((f, i) => (
                    <span key={i} className="ml-2 inline-flex max-w-52 items-center gap-1 text-xs"><span className="truncate">{f.name}</span><button type="button" aria-label={t('Remove :name', { name: f.name })} onClick={() => setData('files', data.files.filter((_, n) => n !== i))}><Icon name="X" size={12} /></button></span>
                ))}
                {Object.entries(errors).filter(([k]) => k.startsWith('files')).map(([k, v]) => <p key={k} role="alert" className="mt-1 text-xs text-(--o-danger)">{v}</p>)}
            </div>
            <div className="modal-footer mt-0!"><button type="submit" className="btn-primary" disabled={form.processing}><Icon name="PaperPlaneTilt" size={16} /> {t(form.processing ? 'Sending…' : submit)}</button></div>
        </form>
    );
}

/** The emails about a lead, client or deal, and what goes out to them by itself. */
export function EmailsPanel({ mail, on, id }: { mail: MailPanel; on: 'lead' | 'client' | 'deal'; id: number }) {
    const [open, setOpen] = useState(false);
    const { emails, people, sequences = [], runs = [], canMail, out } = mail;
    const active = runs.some((r) => r.status === 'active');

    return (
        <Panel
            title={t('Emails')}
            icon="EnvelopeSimple"
            actions={
                <span className="inline-flex flex-wrap justify-end gap-1.5">
                    {sequences.length > 0 && !active && !out && people.length > 0 && (
                        <FormDialog trigger={t('Follow up')} icon="Robot" small variant="outline" title={t('Follow up by itself')} subtitle={t('Emails and reminders go one after the other, and stop when the person answers.')} fields={[{ name: 'sequence_id', label: 'Sequence', type: 'select', options: sequences, required: true }]} action={`/office/crm/runs/${on}/${id}`} submit="Start" />
                    )}
                    {people.length > 0 && canMail && <button type="button" className="btn-primary btn-xs" onClick={() => setOpen(true)}><Icon name="PenNib" size={14} /> {t('Write')}</button>}
                </span>
            }
        >
            {!canMail && <NoMail />}
            {people.length === 0 && <p className="text-(--o-muted)">{t('Nobody here has an email address yet.')}</p>}
            {runs.map((r) => (
                <p key={r.id} className="mb-3 flex flex-wrap items-center gap-2 rounded-xl bg-(--o-tint) px-3 py-2 text-sm">
                    <Icon name="Robot" size={16} /> <span className="min-w-0 font-medium break-words">{r.name}</span>
                    <span className="text-(--o-muted)">{r.status === 'active' ? t('step :a of :b, next on :date', { a: r.step + 1, b: r.steps, date: formatDate(r.next_at) }) : label(r.reason ?? r.status)}</span>
                    {r.status === 'active' && <span className="ml-auto"><ActionButton href={`/office/crm/runs/${r.id}/stop`} icon="Stop">{t('Stop')}</ActionButton></span>}
                </p>
            ))}
            {people[0] && (
                <p className="mb-3 text-xs text-(--o-muted)">
                    {out ? t('Does not want mailings. You can still write by hand.') : t('Gets mailings.')}{' '}
                    <button type="button" className="font-medium text-(--o-primary-dark) hover:underline" onClick={() => router.post(`/office/crm/mailings/${out ? 'back' : 'out'}`, { email: people[0].email }, { preserveScroll: true, onError: showErrors })}>{t(out ? 'Allow them again' : 'Stop them')}</button>
                </p>
            )}
            {emails.length === 0 ? people.length > 0 && <Empty icon="EnvelopeSimple" message={t('No emails yet.')} /> : <EmailList emails={emails} />}
            <Modal wide open={open} onClose={() => setOpen(false)} title={t('Write an email')}>
                <MailForm url={`/office/crm/emails/write/${on}/${id}`} people={people} templates={mail.templates} values={mail.values} onDone={() => setOpen(false)} />
            </Modal>
        </Panel>
    );
}

export function EmailList({ emails, about }: { emails: EmailRow[]; about?: boolean }) {
    return (
        <ul className="divide-y divide-(--o-border)">
            {emails.map((e) => (
                <li key={e.id}>
                    <Link href={`/office/crm/emails/${e.id}`} className="-mx-2 flex items-start gap-3 rounded-xl px-2 py-3 hover:bg-(--o-tint)">
                        <span className={cn('mt-2 size-2 shrink-0 rounded-full', e.unread && 'bg-(--o-primary)')} title={e.unread ? t('Not read yet') : undefined} />
                        <span className="min-w-0 flex-1">
                            <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                <span className={cn('min-w-0 break-words', e.unread ? 'font-semibold' : 'font-medium')}>{e.from_client ? e.name : t('To :name', { name: e.name })}{about && e.about && e.about !== e.name && <span className="font-normal text-(--o-muted)">, {e.about}</span>}</span>
                                <span className="text-xs text-(--o-muted)">{formatDateTime(e.at)}</span>
                            </span>
                            <span className={cn('block break-words', e.unread && 'font-medium')}>{e.subject}</span>
                            <span className="line-clamp-1 text-sm break-all text-(--o-muted)">{e.text}</span>
                            <span className="mt-1 flex flex-wrap items-center gap-2 text-xs text-(--o-muted) empty:hidden">
                                {e.status === 'failed' && <Status value="failed" />}
                                {e.automatic && <span className="inline-flex items-center gap-1"><Icon name="Robot" /> {t('By itself')}</span>}
                                {e.files > 0 && <span className="inline-flex items-center gap-1"><Icon name="Paperclip" /> {e.files}</span>}
                            </span>
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

/** The pages about email, under the menu of sales. */
export function MailTabs({ unread, actions }: { unread?: number; actions?: React.ReactNode }) {
    const path = usePage().url;
    const pages = [['/office/crm/emails', 'Emails'], ['/office/crm/campaigns', 'Campaigns'], ['/office/crm/templates', 'Ready texts']];

    return (
        <div className="mb-5 flex flex-wrap items-center gap-3">
            <nav className="tabs" aria-label={t('Emails')}>
                {pages.map(([url, name]) => <Link key={url} href={url} className="tab" aria-pressed={path.startsWith(url)}>{t(name)}{url === '/office/crm/emails' && !!unread && <span className="rounded-full bg-(--o-primary) px-1.5 text-[10px] text-white">{unread}</span>}</Link>)}
            </nav>
            {actions && <span className="ml-auto inline-flex flex-wrap gap-2">{actions}</span>}
        </div>
    );
}
