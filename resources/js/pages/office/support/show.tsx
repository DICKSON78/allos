import { Link, useForm, usePage, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { ActivityList } from '@/components/office/activity-list';
import { Facts, named } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { Due, FilePicker, HoursBar, Stars, SupportNav } from '@/components/office/support';
import type { Clock } from '@/components/office/support';
import { ActionButton, Avatar, FileLinks, PageHeader, Panel, Status } from '@/components/office/ui';
import { formatDate, formatDateTime, formatMinutes, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, OfficeActivity, Option, Person } from '@/types/office';
import { ShareLink } from '../contracts/show';

type Message = { id: number; from_client: boolean; internal: boolean; name: string | null; email: string | null; body: string; user: Person | null; emailed_at: string | null; read_at: string | null; created_at: string; attachments: Attachment[] };
type Props = {
    ticket: {
        id: number;
        number: string;
        subject: string;
        name: string;
        email: string | null;
        phone: string | null;
        organization: string | null;
        kind: string;
        priority: string;
        channel: string;
        status: string;
        client_id: number | null;
        client: Person | null;
        contact_id: number | null;
        contact: (Person & { position: string | null }) | null;
        contract_id: number | null;
        contract: { id: number; number: string; title: string } | null;
        project_id: number | null;
        project: Person | null;
        assignee_id: number | null;
        assignee: Person | null;
        user: Person | null;
        watchers: Person[];
        task: { id: number; number: number; title: string; status: string; project: { key: string; name: string } } | null;
        rating: number | null;
        rating_note: string | null;
        first_response_at: string | null;
        resolved_at: string | null;
        created_at: string;
        clock: Clock;
        link: string;
    };
    messages: Message[];
    times: { id: number; minutes: number; worked_on: string; note: string | null; covered: boolean; user_id: number | null; user: Person | null }[];
    activities: OfficeActivity[];
    hours: { month: string; included: number; carried: number; used: number; extra: number } | null;
    manage: boolean;
    canMail: boolean;
    follows: boolean;
    priorities: string[];
    kinds: string[];
    taskKinds: string[];
    users: Option[];
    replies: { id: number; title: string; body: string }[];
    projects: (Option & { client_id: number | null })[];
    clients: Option[];
    contracts: Option[];
    contacts: Option[];
    others: (Option & { status: string })[];
};

const link = 'font-medium text-(--o-primary-dark) hover:underline';

export default function TicketPage(p: Props) {
    const { ticket: k, manage } = p;
    const { user, can } = usePage().props.auth;
    const url = `/office/support/${k.id}`;
    const done = k.status === 'resolved' || k.status === 'closed';
    const spam = k.status === 'spam';
    const clientFields: FieldDef[] = [
        { name: 'client_id', label: 'Client', type: 'select', options: p.clients, none: 'Unknown sender' },
        ...(k.client ? [
            { name: 'contact_id', label: 'Contact', type: 'select' as const, options: p.contacts, none: 'Nobody from the list', half: true },
            { name: 'contract_id', label: 'Contract', type: 'select' as const, options: p.contracts, none: 'None', half: true },
            { name: 'project_id', label: 'Project', type: 'select' as const, options: p.projects.filter((x) => x.client_id === k.client_id), none: 'None' },
        ] : []),
        { name: 'name', label: 'Name', required: true },
        { name: 'email', label: 'Email', type: 'email', half: true, hint: 'Answers go here.' },
        { name: 'phone', label: 'Phone', half: true },
    ];

    usePoll(20000, { only: ['ticket', 'messages', 'activities'] });

    return (
        <>
            <PageHeader title={k.subject} subtitle={[k.number, label(k.kind), k.client?.name ?? k.name].join(' · ')} icon="Lifebuoy" back="/office/support" badge={<><Status value={k.priority} /><Status value={k.status} /></>}>
                {!spam && <FormDialog trigger={t('Edit')} icon="PencilSimple" small variant="outline" title={t('Edit ticket')} subtitle={t('Another priority also changes by when we promised to help.')} fields={[{ name: 'subject', label: 'Subject', required: true }, { name: 'kind', label: 'Kind', type: 'select', options: named(p.kinds), half: true }, { name: 'priority', label: 'Priority', type: 'select', options: named(p.priorities), half: true }]} initial={{ subject: k.subject, kind: k.kind, priority: k.priority }} action={url} method="put" />}
                {!spam && <ActionButton href={`${url}/watch`} icon={p.follows ? 'EyeSlash' : 'Eye'}>{p.follows ? t('Stop following') : t('Follow')}</ActionButton>}
                {manage && !done && !spam && p.others.length > 0 && <FormDialog trigger={t('Merge')} icon="GitBranch" small variant="outline" title={t('Put two tickets together')} subtitle={t('The messages and the time move to the other ticket, and this one is closed.')} fields={[{ name: 'into_id', label: 'Ticket that stays', type: 'select', options: p.others, required: true }]} action={`${url}/merge`} submit="Merge" />}
                {manage && !done && !spam && !k.client && <ActionButton href={`${url}/status`} data={{ status: 'spam' }} icon="XCircle" confirm={t('Move it to the spam? It is deleted after 30 days.')}>{t('Spam')}</ActionButton>}
                {spam && <ActionButton href={`${url}/status`} data={{ status: 'open' }} icon="ArrowUUpLeft" variant="primary">{t('No spam')}</ActionButton>}
                {spam && manage && <ActionButton href={url} method="delete" icon="Trash" confirm={t('Delete this ticket for good?')}>{t('Delete')}</ActionButton>}
                {k.status === 'waiting' && <ActionButton href={`${url}/status`} data={{ status: 'open' }} icon="Play">{t('Go on')}</ActionButton>}
                {done && <ActionButton href={`${url}/status`} data={{ status: 'open' }} icon="ArrowUUpLeft">{t('Open again')}</ActionButton>}
                {!done && !spam && <ActionButton href={`${url}/status`} data={{ status: 'resolved' }} icon="Check" variant="primary">{t('Solved')}</ActionButton>}
                {k.status === 'resolved' && <ActionButton href={`${url}/status`} data={{ status: 'closed' }} icon="Archive">{t('Close')}</ActionButton>}
            </PageHeader>
            <SupportNav />
            {(!k.email || !p.canMail) && !spam && <ShareLink link={k.link} text={t(p.canMail ? 'There is no email address. Send the client this link, so they can read and answer:' : 'Email is not set up. Send the client this link, so they can read and answer:')} />}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_360px]">
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Conversation')} icon="ChatsCircle">
                        <ol className="grid gap-4">
                            {p.messages.map((m) => <Entry key={m.id} message={m} />)}
                        </ol>
                        {!spam && <Reply url={url} ticket={k} replies={p.replies} users={p.users} canMail={p.canMail} />}
                    </Panel>
                    <Panel title={t('History')} icon="Clock"><ActivityList items={p.activities} /></Panel>
                </div>
                <div className="grid min-w-0 gap-5">
                    <Panel title={t('Promise')} icon="Timer">
                        {!done && !spam && <p className="mb-3 text-base"><Due clock={k.clock} status={k.status} /></p>}
                        <Facts
                            rows={[
                                ['First answer', k.first_response_at ? <InTime key="a" at={k.first_response_at} ok={k.clock.answered_in_time} /> : t('by :date', { date: formatDateTime(k.clock.respond_by) })],
                                ['Solution', k.resolved_at ? <InTime key="s" at={k.resolved_at} ok={k.clock.solved_in_time} /> : k.status === 'waiting' ? t('Stands still until the client answers') : t('by :date', { date: formatDateTime(k.clock.resolve_by) })],
                            ]}
                        />
                        {k.rating && <div className="mt-4 border-t border-(--o-border) pt-3"><Stars value={k.rating} />{k.rating_note && <p className="mt-1 break-words">{k.rating_note}</p>}</div>}
                    </Panel>
                    <Panel title={t('Client')} icon="Handshake" actions={manage && <FormDialog triggerTitle={t('Change the client')} icon="PencilSimple" small variant="outline" title={t('Who is it for?')} subtitle={k.client ? undefined : t('Choose the client first. Contacts, contracts and projects follow.')} fields={clientFields} initial={{ client_id: k.client_id, contact_id: k.contact_id, contract_id: k.contract_id, project_id: k.project_id, name: k.name, email: k.email, phone: k.phone }} action={url} method="put" />}>
                        {!k.client && <p className="mb-3 rounded-xl bg-amber-50 px-3 py-2 text-amber-900">{t('Unknown sender.')} {manage && t('Choose the client, or move it to the spam.')}{k.organization && ` ${t('They wrote ":name" as their organization.', { name: k.organization })}`}</p>}
                        <Facts
                            rows={([
                                k.client && ['Client', can.includes('crm.manage') ? <Link key="c" href={`/office/clients/${k.client.id}`} className={link}>{k.client.name}</Link> : k.client.name],
                                ['Name', [k.name, k.contact?.position].filter(Boolean).join(', ')],
                                ['Email', k.email && <a key="e" href={`mailto:${k.email}`} className={`${link} break-all`}>{k.email}</a>],
                                ['Phone', k.phone && <a key="p" href={`tel:${k.phone.replaceAll(' ', '')}`} className={link}>{k.phone}</a>],
                                k.contract && ['Contract', can.includes('contracts.view') ? <Link key="k" href={`/office/contracts/${k.contract.id}`} className={link}>{k.contract.number}</Link> : k.contract.number],
                                k.project && ['Project', <Link key="j" href={`/office/projects/${k.project.id}`} className={link}>{k.project.name}</Link>],
                                ['Came by', label(k.channel)],
                                ['Opened', formatDateTime(k.created_at)],
                                k.user && ['Entered by', k.user.name],
                            ] as ([string, ReactNode] | false | null)[]).filter((r) => !!r)}
                        />
                    </Panel>
                    <Panel title={t('People')} icon="Users">
                        <Facts rows={[['Responsible', <span key="r" className="inline-flex items-center gap-2">{k.assignee?.name ?? t('Nobody')}{manage && <FormDialog triggerTitle={t('Give it to somebody')} icon="UserSwitch" small variant="outline" title={t('Who takes care of it?')} fields={[{ name: 'assignee_id', label: 'Responsible', type: 'select', options: p.users, none: 'Nobody yet' }]} initial={{ assignee_id: k.assignee_id }} action={`${url}/assign`} />}</span>], ['Following', <span key="w" className="inline-flex items-center gap-2">{k.watchers.map((w) => w.name).join(', ') || t('Nobody')}{manage && <FormDialog triggerTitle={t('Who follows it')} icon="UserPlus" small variant="outline" title={t('Who follows it?')} subtitle={t('They can open the ticket and hear about answers.')} fields={[{ name: 'user_ids', label: 'People', type: 'people', options: p.users }]} initial={{ user_ids: k.watchers.map((w) => w.id) }} action={`${url}/watch`} />}</span>]]} />
                        {manage && k.assignee_id !== user.id && !done && !spam && <div className="mt-3"><ActionButton href={`${url}/assign`} data={{ assignee_id: user.id }} icon="User">{t('I take it')}</ActionButton></div>}
                    </Panel>
                    <Panel title={t('Task')} icon="ListChecks" actions={!k.task && !spam && p.projects.length > 0 && <FormDialog trigger={t('Make a task')} icon="Plus" small variant="outline" title={t('Make a task from this ticket')} subtitle={t('For work in a project. Whoever has the ticket hears when the task is finished.')} fields={[{ name: 'project_id', label: 'Project', type: 'select', options: [...p.projects].sort((a, b) => Number(b.client_id === k.client_id) - Number(a.client_id === k.client_id)), required: true }, { name: 'title', label: 'Title', required: true }, { name: 'description', label: 'Description', type: 'textarea', rows: 5 }, { name: 'kind', label: 'Kind', type: 'select', options: named(p.taskKinds), half: true }, { name: 'priority', label: 'Priority', type: 'select', options: named(p.priorities), half: true }, { name: 'assignee_id', label: 'Assigned to', type: 'select', options: p.users, none: 'Nobody yet', half: true }, { name: 'due_on', label: 'Due', type: 'date', half: true }]} initial={{ project_id: k.project_id, title: k.subject, description: `${p.messages.find((m) => m.from_client)?.body ?? ''}\n\n${t('Ticket')} ${k.number}: ${window.location.origin}${url}`.trim(), kind: k.kind === 'incident' ? 'bug' : 'task', priority: k.priority }} action={`${url}/task`} submit="Create" />}>
                        {k.task ? <p><Link href={`/office/tasks/${k.task.id}`} className={link}>{k.task.project.key}-{k.task.number} {k.task.title}</Link> <span className="ml-1"><Status value={k.task.status} /></span></p> : <p className="text-(--o-muted)">{t('No task in a project.')}</p>}
                    </Panel>
                    <Panel title={t('Time')} icon="ClockUser" actions={!spam && <FormDialog trigger={t('Log time')} icon="Plus" small variant="outline" title={t('Log time')} fields={[{ name: 'minutes', label: 'Minutes', type: 'number', min: '1', max: '1440', required: true, half: true }, { name: 'worked_on', label: 'Day', type: 'date', max: isoDate(), required: true, half: true }, { name: 'note', label: 'What did you do?' }, ...(k.contract ? [{ name: 'covered', label: 'Count it against the hours of the contract', type: 'checkbox' as const, hint: 'Leave it out when the fault was ours.' }] : [])]} initial={{ worked_on: isoDate(), covered: true }} action={`${url}/times`} />}>
                        {p.hours && <div className="mb-4"><HoursBar month={p.hours} /></div>}
                        {p.times.length === 0 && <p className="text-(--o-muted)">{t('No time yet.')}</p>}
                        <ul className="divide-y divide-(--o-border)">
                            {p.times.map((x) => (
                                <li key={x.id} className="flex items-start justify-between gap-3 py-2">
                                    <span className="min-w-0">
                                        <strong className="font-medium tabular-nums">{formatMinutes(x.minutes)}</strong> {x.user?.name}
                                        <span className="block text-xs break-words text-(--o-muted)">{[formatDate(x.worked_on), x.note, k.contract && !x.covered && t('not counted')].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    {(manage || x.user_id === user.id) && <ActionButton href={`${url}/times/${x.id}`} method="delete" icon="Trash" title={t('Remove')} confirm={t('Remove this time?')} />}
                                </li>
                            ))}
                        </ul>
                        {p.times.length > 1 && <p className="mt-2 border-t border-(--o-border) pt-2 text-right font-medium tabular-nums">{t('Total :time', { time: formatMinutes(p.times.reduce((s, x) => s + x.minutes, 0)) })}</p>}
                    </Panel>
                </div>
            </div>
        </>
    );
}

function InTime({ at, ok }: { at: string; ok: boolean | null }) {
    return <span className={ok === false ? 'text-(--o-danger)' : undefined}>{formatDateTime(at)}<span className="block text-xs font-normal">{ok === false ? t('late') : t('in time')}</span></span>;
}

function Entry({ message: m }: { message: Message }) {
    const name = m.from_client ? (m.name ?? t('Client')) : (m.user?.name ?? t('Office'));

    return (
        <li className="flex gap-3">
            <Avatar name={name} />
            <div className={cn('min-w-0 flex-1 rounded-2xl border px-4 py-3', m.internal ? 'border-amber-200 bg-amber-50' : m.from_client ? 'border-(--o-border) bg-white' : 'border-transparent bg-(--o-tint)')}>
                <p className="flex flex-wrap justify-between gap-x-3 text-xs text-(--o-muted)">
                    <span><strong className="text-sm font-medium text-(--o-text)">{name}</strong> {m.internal && <span className="ml-1 font-medium text-amber-800">{t('Internal note')}</span>}</span>
                    <span>{[formatDateTime(m.created_at), !m.from_client && !m.internal && (m.read_at ? t('Read') : m.emailed_at ? t('Emailed') : null)].filter(Boolean).join(' · ')}</span>
                </p>
                <p className="mt-1.5 leading-relaxed break-words whitespace-pre-line">{m.body}</p>
                {m.attachments.length > 0 && <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1"><FileLinks files={m.attachments} /></p>}
            </div>
        </li>
    );
}

function Reply({ url, ticket, replies, users, canMail }: { url: string; ticket: Props['ticket']; replies: Props['replies']; users: Option[]; canMail: boolean }) {
    const [internal, setInternal] = useState(false);
    const form = useForm<{ body: string; internal: boolean; next: string; files: File[] }>({ body: '', internal: false, next: 'waiting', files: [] });
    const errors = form.errors as Partial<Record<string, string>>;
    const at = internal ? /(?:^|\s)@([\p{L} ]{0,30})$/u.exec(form.data.body)?.[1] : undefined;
    const people = at === undefined ? [] : users.filter((u) => u.name.toLowerCase().startsWith(at.toLowerCase())).slice(0, 6);
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, internal }));
        form.post(`${url}/messages`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={send} className="mt-5 border-t border-(--o-border) pt-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div className="tabs" role="tablist" aria-label={t('Kind of message')}>
                    {[false, true].map((v) => <button key={String(v)} type="button" role="tab" aria-selected={internal === v} className="tab" onClick={() => setInternal(v)}><Icon name={v ? 'LockSimple' : 'PaperPlaneTilt'} size={14} /> {t(v ? 'Internal note' : 'Answer the client')}</button>)}
                </div>
                {!internal && replies.length > 0 && (
                    <select className="form-select max-w-56" aria-label={t('Ready answers')} value="" onChange={(e) => { const r = replies.find((x) => String(x.id) === e.target.value); if (r) { form.setData('body', `${form.data.body ? `${form.data.body}\n\n` : ''}${r.body.replaceAll(':name', ticket.name).replaceAll(':number', ticket.number)}`); } }}>
                        <option value="">{t('Ready answers')}</option>
                        {replies.map((r) => <option key={r.id} value={r.id}>{r.title}</option>)}
                    </select>
                )}
            </div>
            <textarea className={cn('form-textarea', internal && 'bg-amber-50!')} rows={6} required maxLength={20000} aria-label={internal ? t('Internal note') : t('Answer the client')} placeholder={internal ? t('Only the office sees this. Write @ to ask a colleague.') : t('Write to :name', { name: ticket.name })} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            {people.length > 0 && (
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                    {people.map((u) => <button key={u.id} type="button" className="btn-outline btn-xs" onClick={() => form.setData('body', `${form.data.body.slice(0, form.data.body.length - (at?.length ?? 0))}${u.name} `)}>@{u.name}</button>)}
                </div>
            )}
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <button type="submit" className="btn-primary" disabled={form.processing || !form.data.body.trim()}>{form.processing ? t('Sending…') : internal ? t('Add note') : ticket.email && canMail ? t('Send') : t('Save answer')}</button>
                {!internal && (
                    <label className="flex items-center gap-2">
                        <span className="text-(--o-muted)">{t('then')}</span>
                        <select className="form-select w-auto!" value={form.data.next} onChange={(e) => form.setData('next', e.target.value)}>
                            <option value="waiting">{t('wait for the client')}</option>
                            <option value="open">{t('keep working on it')}</option>
                            <option value="resolved">{t('mark it as solved')}</option>
                        </select>
                    </label>
                )}
                <FilePicker files={form.data.files} onChange={(files) => form.setData('files', files)} />
            </div>
            {Object.values(errors).map((e) => <p key={e} role="alert" className="mt-2 text-xs text-(--o-danger)">{e}</p>)}
        </form>
    );
}
