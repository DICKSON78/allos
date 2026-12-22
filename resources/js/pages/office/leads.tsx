import { Link, router } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, PageHeader } from '@/components/office/ui';
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Lead = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    organization: string | null;
    service: string | null;
    message: string | null;
    notes: string | null;
    source: string;
    status: string;
    owner_id: number | null;
    owner: Person | null;
    client_id: number | null;
    created_at: string;
    value: number;
    follow_up_on: string | null;
    activities: {
        id: number;
        action: string;
        created_at: string;
        user: Person | null;
    }[];
};

export default function Leads({
    leads,
    statuses,
    users,
}: {
    leads: Lead[];
    statuses: string[];
    users: Option[];
}) {
    const statusOptions = statuses.map((s) => ({ id: s, name: label(s) }));
    const fields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true, half: true },
        { name: 'organization', label: 'Organization', half: true },
        {
            name: 'email',
            label: 'Email',
            type: 'email',
            required: true,
            half: true,
        },
        { name: 'phone', label: 'Phone', half: true },
        { name: 'service', label: 'Interested in' },
        {
            name: 'status',
            label: 'Status',
            type: 'select',
            options: statusOptions,
            half: true,
        },
        {
            name: 'owner_id',
            label: 'Responsible',
            type: 'select',
            options: users,
            none: 'Nobody yet',
            half: true,
        },
        {
            name: 'value',
            label: 'Expected value (TZS)',
            half: true,
            placeholder: '5,000,000',
        },
        {
            name: 'follow_up_on',
            label: 'Next contact',
            type: 'date',
            half: true,
        },
        { name: 'notes', label: 'Notes', type: 'textarea', rows: 3 },
    ];

    return (
        <>
            <PageHeader
                title={t('Leads')}
                subtitle={t(
                    'People who may become clients, including website enquiries',
                )}
                icon="Funnel"
            >
                <FormDialog
                    trigger={t('Add lead')}
                    icon="Plus"
                    title={t('Add lead')}
                    fields={fields}
                    action="/office/leads"
                />
            </PageHeader>
            <div className="-mx-1 flex gap-4 overflow-x-auto px-1 pb-4">
                {statuses.map((status) => {
                    const items = leads.filter((l) => l.status === status);
                    const total = items.reduce((sum, l) => sum + l.value, 0);

                    return (
                        <section
                            key={status}
                            aria-label={label(status)}
                            className="w-72 shrink-0 rounded-2xl bg-[#e9eff7] p-3"
                        >
                            <h2 className="mb-3 flex justify-between px-1 text-[13px] font-semibold">
                                {label(status)}
                                <span className="text-(--o-muted)">
                                    {items.length}
                                    {total > 0 && ` · ${formatMoney(total, 'TZS')}`}
                                </span>
                            </h2>
                            <div className="space-y-2.5">
                                {items.map((l) => (
                                    <article
                                        key={l.id}
                                        className="rounded-xl border border-(--o-border) bg-white p-3.5"
                                    >
                                        <p className="font-medium">
                                            {l.organization || l.name}
                                        </p>
                                        <p className="text-xs break-words text-(--o-muted)">
                                            {l.organization && `${l.name} · `}
                                            <a
                                                href={`mailto:${l.email}`}
                                                className="hover:text-(--o-primary)"
                                            >
                                                {l.email}
                                            </a>
                                            {l.phone && ` · ${l.phone}`}
                                        </p>
                                        {l.service && (
                                            <p className="mt-2 text-xs font-medium text-(--o-primary-dark)">
                                                {l.service}
                                            </p>
                                        )}
                                        {l.message && (
                                            <details className="mt-2 text-xs">
                                                <summary className="cursor-pointer text-(--o-muted)">
                                                    {t('Message')}
                                                </summary>
                                                <p className="mt-1 break-words whitespace-pre-line">
                                                    {l.message}
                                                </p>
                                            </details>
                                        )}
                                        <p className="mt-2 text-xs text-(--o-muted)">
                                            {label(l.source)} ·{' '}
                                            {formatDate(l.created_at)}
                                            {l.owner && ` · ${l.owner.name}`}
                                        </p>
                                        {l.value > 0 && (
                                            <p className="mt-1 font-medium tabular-nums">
                                                {formatMoney(l.value, 'TZS')}
                                            </p>
                                        )}
                                        {l.follow_up_on && !['won', 'lost'].includes(l.status) && (
                                            <p className="mt-1.5">
                                                <span className={`badge badge-${l.follow_up_on <= isoDate() ? 'danger' : 'info'}`}>
                                                    {t('Contact on :date', { date: formatDate(l.follow_up_on) })}
                                                </span>
                                            </p>
                                        )}
                                        {l.activities.length > 0 && (
                                            <details className="mt-2 text-xs">
                                                <summary className="cursor-pointer text-(--o-muted)">
                                                    {t('History')} ({l.activities.length})
                                                </summary>
                                                <ul className="mt-1.5 space-y-1.5">
                                                    {l.activities.map((a) => (
                                                        <li key={a.id} className="break-words">
                                                            {a.action}
                                                            <span className="block text-(--o-muted)">
                                                                {a.user?.name} · {formatDate(a.created_at)}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </details>
                                        )}
                                        <div className="mt-3 flex flex-wrap items-center gap-1.5">
                                            <select
                                                aria-label={t(
                                                    'Status of :name',
                                                    { name: l.name },
                                                )}
                                                className="rounded-full border border-(--o-border) px-2 py-1.5 text-xs"
                                                value={l.status}
                                                onChange={(e) =>
                                                    router.post(
                                                        `/office/leads/${l.id}/move`,
                                                        {
                                                            status: e.target
                                                                .value,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                {statusOptions.map((o) => (
                                                    <option
                                                        key={o.id}
                                                        value={o.id}
                                                    >
                                                        {o.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <FormDialog
                                                icon="ChatCircleText"
                                                small
                                                variant="outline"
                                                triggerTitle={t('Log a contact')}
                                                title={t('Log a contact')}
                                                fields={[
                                                    { name: 'note', label: 'What was said or agreed', required: true },
                                                    { name: 'follow_up_on', label: 'Next contact', type: 'date' },
                                                ]}
                                                action={`/office/leads/${l.id}/log`}
                                            />
                                            <FormDialog
                                                icon="PencilSimple"
                                                small
                                                variant="outline"
                                                triggerTitle={t('Edit')}
                                                title={t('Edit lead')}
                                                fields={fields}
                                                initial={{
                                                    name: l.name,
                                                    organization:
                                                        l.organization,
                                                    email: l.email,
                                                    phone: l.phone,
                                                    service: l.service,
                                                    status: l.status,
                                                    owner_id: l.owner_id,
                                                    notes: l.notes,
                                                    value: l.value || null,
                                                    follow_up_on: l.follow_up_on,
                                                }}
                                                action={`/office/leads/${l.id}`}
                                                method="put"
                                            />
                                            <ActionButton
                                                href={`/office/leads/${l.id}`}
                                                method="delete"
                                                icon="Trash"
                                                title={t('Delete')}
                                                confirm={t('Delete this lead?')}
                                            />
                                            {l.client_id ? (
                                                <Link
                                                    href={`/office/clients/${l.client_id}`}
                                                    className="btn-outline btn-xs"
                                                >
                                                    {t('Client')}
                                                </Link>
                                            ) : (
                                                <ActionButton
                                                    href={`/office/leads/${l.id}/convert`}
                                                    icon="Handshake"
                                                    title={t(
                                                        'Convert to client',
                                                    )}
                                                />
                                            )}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        </section>
                    );
                })}
            </div>
        </>
    );
}
