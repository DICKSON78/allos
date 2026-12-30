import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { TagChip } from '@/components/office/crm';
import type { CustomField, Tag } from '@/components/office/crm';
import type { Stage } from '@/components/office/deal-form';
import { DialogForm, FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { named } from '@/components/office/finance';
import { NoMail } from '@/components/office/mail';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, Empty, PageHeader, Panel, Status, Tabs } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Pipeline = { id: number; name: string; active: boolean; deals_count: number; stages: (Stage & { deals_count: number })[] };
type Props = { pipelines: Pipeline[]; fields: Partial<Record<'lead' | 'client' | 'deal', CustomField[]>>; types: string[]; tags: (Tag & { used: number })[]; colors: string[]; settings: Record<string, string | null>; hasPassword: boolean; mailbox: { at: string; error: string | null } | null; canMail: boolean };
const url = '/office/crm/setup';

const stageFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, half: true },
    { name: 'chance', label: 'Chance to win (%)', type: 'number', min: '0', max: '100', required: true, half: true, hint: 'The forecast counts with it.' },
    { name: 'cold_days', label: 'Cold after (days)', type: 'number', min: '1', max: '365', half: true, hint: 'Without a contact or a next step. Empty: never.' },
    { name: 'todo_days', label: 'Follow-up after (days)', type: 'number', min: '0', max: '90', half: true },
    { name: 'todo', label: 'Follow-up that is planned when a deal arrives here', placeholder: 'Call to learn what they need' },
    { name: 'on_quote', label: 'Deals come here when their quotation is sent', type: 'checkbox' },
];

export default function CrmSetup({ pipelines, fields, types, tags, colors, settings, hasPassword, mailbox, canMail }: Props) {
    const { auth, errors } = usePage().props;
    const [tab, setTab] = useState<'pipelines' | 'fields' | 'tags' | 'mail'>('pipelines');

    return (
        <>
            <PageHeader title={t('Set up sales')} subtitle={t('Pipelines and their stages, your own fields, and tags')} icon="GearSix">
                <Link href="/office/crm/duplicates" className="btn-outline"><Icon name="Copy" size={16} /> {t('Duplicates')}</Link>
                <Link href="/office/crm/automation" className="btn-outline"><Icon name="Robot" size={16} /> {t('Automation')}</Link>
            </PageHeader>
            <SalesNav />
            <Tabs className="mb-5" name={t('Part')} active={tab} onChange={setTab} items={[{ key: 'pipelines', label: 'Pipelines', icon: 'Kanban' }, { key: 'fields', label: 'Fields', icon: 'ListChecks' }, { key: 'tags', label: 'Tags', icon: 'Tag' }, ...(auth.can.includes('settings.manage') ? [{ key: 'mail' as const, label: 'Email', icon: 'EnvelopeSimple' as const }] : [])]} />
            {tab === 'pipelines' && (
                <div className="grid gap-5 *:min-w-0">
                    {pipelines.map((p) => (
                        <Panel
                            key={p.id}
                            title={p.name}
                            icon="Kanban"
                            actions={
                                <span className="inline-flex flex-wrap items-center gap-1.5">
                                    {!p.active && <Status value="inactive" />}
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit pipeline')} fields={[{ name: 'name', label: 'Name', required: true }, { name: 'active', label: 'In use', type: 'checkbox' }]} initial={{ name: p.name, active: p.active }} action={`${url}/pipelines/${p.id}`} method="put" />
                                    {p.deals_count === 0 && pipelines.length > 1 && <ActionButton href={`${url}/pipelines/${p.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove this pipeline?')} />}
                                    <FormDialog trigger={t('Add stage')} icon="Plus" small title={t('Add stage')} fields={stageFields} initial={{ chance: 50 }} action={`${url}/pipelines/${p.id}/stages`} />
                                </span>
                            }
                        >
                            <ol className="flex gap-3 overflow-x-auto pb-1">
                                {p.stages.map((s, i) => (
                                    <li key={s.id} className="flex w-60 shrink-0 flex-col rounded-2xl border border-(--o-border) p-4">
                                        <p className="flex items-start justify-between gap-2 font-semibold"><span className="break-words">{s.name}</span><span className="text-(--o-primary-dark) tabular-nums">{s.chance}%</span></p>
                                        <ul className="mt-2 flex-1 space-y-1 text-xs text-(--o-muted)">
                                            <li>{t(':n deals', { n: s.deals_count })}</li>
                                            {s.cold_days && <li>{t('Cold after :n days', { n: s.cold_days })}</li>}
                                            {s.todo && <li>{t('Plans ":what" after :n days', { what: s.todo, n: s.todo_days ?? 1 })}</li>}
                                            {s.on_quote && <li>{t('When a quotation is sent')}</li>}
                                        </ul>
                                        <span className="mt-3 inline-flex gap-1.5">
                                            {i > 0 && <ActionButton href={`${url}/stages/${s.id}/move`} data={{ by: -1 }} icon="CaretLeft" title={t('Move :name to the left', { name: s.name })} />}
                                            {i < p.stages.length - 1 && <ActionButton href={`${url}/stages/${s.id}/move`} data={{ by: 1 }} icon="CaretRight" title={t('Move :name to the right', { name: s.name })} />}
                                            <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit stage')} fields={stageFields} initial={{ name: s.name, chance: s.chance, cold_days: s.cold_days, todo: s.todo, todo_days: s.todo_days, on_quote: s.on_quote }} action={`${url}/stages/${s.id}`} method="put" />
                                            {s.deals_count === 0 && p.stages.length > 1 && <ActionButton href={`${url}/stages/${s.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the stage :name?', { name: s.name })} />}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </Panel>
                    ))}
                    <span><FormDialog trigger={t('Add pipeline')} icon="Plus" variant="outline" title={t('Add pipeline')} subtitle={t('For work that is sold in another way, such as renewals or training')} fields={[{ name: 'name', label: 'Name', required: true }]} action={`${url}/pipelines`} /></span>
                </div>
            )}
            {tab === 'fields' && (
                <div className="grid items-start gap-5 xl:grid-cols-3">
                    {(['lead', 'client', 'deal'] as const).map((on) => (
                        <Panel
                            key={on}
                            title={t({ lead: 'Leads', client: 'Clients', deal: 'Deals' }[on])}
                            icon={({ lead: 'Funnel', client: 'Handshake', deal: 'Target' } as const)[on]}
                            actions={
                                <FormDialog
                                    trigger={t('Add')}
                                    icon="Plus"
                                    small
                                    title={t('Add field')}
                                    fields={[{ name: 'label', label: 'Name', required: true, placeholder: 'Number of students' }, { name: 'type', label: 'Type', type: 'select', options: named(types) }, { name: 'options', label: 'Choices', type: 'textarea', rows: 4, hint: 'Only for a choice. One on each line.' }, { name: 'required', label: 'Has to be filled in', type: 'checkbox' }]}
                                    extra={{ on }}
                                    action={`${url}/fields`}
                                />
                            }
                        >
                            {!fields[on]?.length && <Empty icon="ListChecks" message={t('No fields of your own yet.')} />}
                            <ul className="divide-y divide-(--o-border)">
                                {fields[on]?.map((f) => (
                                    <li key={f.id} className="flex items-center justify-between gap-3 py-3">
                                        <span className="min-w-0">
                                            <span className="font-medium break-words">{f.label}{f.required && <span className="text-(--o-danger)"> *</span>}</span>
                                            <span className="block text-xs break-words text-(--o-muted)">{[label(f.type), f.options?.join(', ')].filter(Boolean).join(': ')}</span>
                                        </span>
                                        <span className="inline-flex shrink-0 gap-1.5">
                                            <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit field')} fields={[{ name: 'label', label: 'Name', required: true }, ...(f.type === 'choice' ? [{ name: 'options', label: 'Choices', type: 'textarea', rows: 5, hint: 'One on each line.' } as FieldDef] : []), { name: 'required', label: 'Has to be filled in', type: 'checkbox' }]} initial={{ label: f.label, options: f.options?.join('\n') ?? '', required: f.required }} action={`${url}/fields/${f.id}`} method="put" />
                                            <ActionButton href={`${url}/fields/${f.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the field :name and every answer in it?', { name: f.label })} />
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    ))}
                    <p className="flex items-start gap-2 text-sm text-(--o-muted) xl:col-span-3"><Icon name="Info" size={16} /> {t('When a lead is converted, answers go along to fields with the same name.')}</p>
                </div>
            )}
            {tab === 'mail' && (
                <Panel title={t('Mailbox of sales')} icon="EnvelopeSimple" className="max-w-3xl" actions={settings.sales_imap_host && <ActionButton href={`${url}/mail/test`} icon="Plugs">{t('Test')}</ActionButton>}>
                    <p className="mb-4 text-(--o-muted)">{t('Answers go to the lead or client they belong to, and emails of strangers become leads. It is read every minute. When only support has a mailbox, answers to sales arrive there and are brought here.')}</p>
                    {!canMail && <NoMail />}
                    {settings.sales_mailbox_on === '1' && mailbox && <p className={`mb-4 rounded-xl px-3 py-2 break-words ${mailbox.error ? 'bg-red-50 text-red-800' : 'bg-(--o-tint)'}`}>{mailbox.error ? t('Could not be read: :error', { error: mailbox.error }) : t('Read at :time', { time: formatDateTime(mailbox.at) })}</p>}
                    {errors.mailbox && <p role="alert" className="mb-4 break-words text-(--o-danger)">{errors.mailbox}</p>}
                    <DialogForm
                        key={String(hasPassword)}
                        fields={[
                            { name: 'campaign_per_hour', label: 'Campaign emails in an hour', type: 'number', min: '10', max: '5000', required: true, hint: 'Hosting packages stop a server that sends too many. Ask yours before you raise it.' },
                            { name: 'sales_mailbox_on', label: 'Read a mailbox for sales', type: 'checkbox' },
                            { name: 'sales_email', label: 'Address of sales', type: 'email', placeholder: 'sales@allos.co.tz' },
                            { name: 'sales_imap_host', label: 'Server (IMAP)', placeholder: 'mail.allos.co.tz', half: true },
                            { name: 'sales_imap_port', label: 'Port', type: 'number', required: true, half: true, hint: 'Usually 993.' },
                            { name: 'sales_imap_username', label: 'Username', half: true, hint: 'Mostly the whole address.' },
                            { name: 'sales_imap_password', label: 'Password', type: 'password', half: true, hint: hasPassword ? 'Leave empty to keep the saved one.' : undefined },
                            { name: 'sales_imap_folder', label: 'Folder', required: true, half: true },
                        ]}
                        initial={{ ...settings, sales_mailbox_on: settings.sales_mailbox_on === '1' }}
                        action={`${url}/mail`}
                        method="put"
                        onDone={() => {}}
                    />
                </Panel>
            )}
            {tab === 'tags' && (
                <Panel title={t('Tags')} icon="Tag">
                    {tags.length === 0 && <Empty icon="Tag" message={t('No tags yet. Type one on the page of a lead, client or deal.')} />}
                    <ul className="divide-y divide-(--o-border)">
                        {tags.map((x) => (
                            <li key={x.id} className="flex items-center justify-between gap-3 py-3">
                                <span className="flex min-w-0 items-center gap-3"><TagChip tag={x} /><span className="text-xs text-(--o-muted)">{t('Used :n times', { n: x.used })}</span></span>
                                <span className="inline-flex shrink-0 gap-1.5">
                                    <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} title={t('Edit tag')} fields={[{ name: 'name', label: 'Name', required: true }, { name: 'color', label: 'Colour', type: 'select', options: named(colors) }]} initial={{ name: x.name, color: x.color }} action={`${url}/tags/${x.id}`} method="put" />
                                    <ActionButton href={`${url}/tags/${x.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the tag :name everywhere?', { name: x.name })} />
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </>
    );
}
