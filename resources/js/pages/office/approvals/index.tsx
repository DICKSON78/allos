import { Link } from '@inertiajs/react';
import { ApprovalsNav } from '@/components/office/approvals';
import { FormDialog } from '@/components/office/form';
import { ActionButton, DecideButtons, Empty, PageHeader, Panel } from '@/components/office/ui';
import { formatDate, formatDateTime, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Waiting = { type: string; id: number; label: string; url: string; level: string; position: number; signature: boolean; requester: string; since: string; facts: Record<string, string> };
type Props = {
    waiting: Waiting[];
    away: { id: number; delegate: Person; starts_on: string; ends_on: string }[];
    standing: { id: number; user: Person; ends_on: string }[];
    users: Option[];
};

export default function Approvals({ waiting, away, standing, users }: Props) {
    return (
        <>
            <PageHeader title={t('Approvals')} subtitle={t('Everything that waits for your decision')} icon="CheckCircle">
                <FormDialog
                    trigger={t('I will be away')}
                    icon="CalendarBlank"
                    variant="outline"
                    title={t('Somebody decides for me')}
                    subtitle={t('Your colleague gets your approvals on these days. You keep them too.')}
                    fields={[
                        { name: 'delegate_id', label: 'Colleague', type: 'select', options: users, required: true },
                        { name: 'starts_on', label: 'From', type: 'date', required: true, half: true },
                        { name: 'ends_on', label: 'To', type: 'date', required: true, half: true },
                    ]}
                    initial={{ starts_on: isoDate() }}
                    action="/office/approvals/away"
                />
            </PageHeader>
            <ApprovalsNav />
            {(away.length > 0 || standing.length > 0) && (
                <Panel title={t('Away')} icon="CalendarBlank" className="mb-5">
                    <ul className="grid gap-2">
                        {away.map((a) => (
                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-3">
                                {t(':who decides for you from :from to :to', { who: a.delegate.name, from: formatDate(a.starts_on), to: formatDate(a.ends_on) })}
                                <ActionButton href={`/office/approvals/away/${a.id}`} method="delete" icon="X">{t('Stop')}</ActionButton>
                            </li>
                        ))}
                        {standing.map((a) => (
                            <li key={a.id}>{t('You decide for :who until :to', { who: a.user.name, to: formatDate(a.ends_on) })}</li>
                        ))}
                    </ul>
                </Panel>
            )}
            {waiting.length === 0 ? (
                <div className="card"><Empty icon="CheckCircle" message={t('Nothing waits for you.')} /></div>
            ) : (
                <ul className="grid gap-4 xl:grid-cols-2">
                    {waiting.map((w) => (
                        <li key={w.url} className="card flex flex-col gap-3 p-5!">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <span className="min-w-0">
                                    <Link href={w.url} className="text-base font-semibold hover:underline">{w.label}</Link>
                                    <span className="block text-xs text-(--o-muted)">{w.requester}, {formatDateTime(w.since)}</span>
                                </span>
                                <span className="badge badge-info">{t('Level :at', { at: w.position })}{w.level !== 'Approval' && `: ${w.level}`}</span>
                            </div>
                            <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1">
                                {Object.entries(w.facts).map(([name, value]) => (
                                    <div key={name} className="contents">
                                        <dt className="text-(--o-muted)">{t(name)}</dt>
                                        <dd className="line-clamp-2 break-words">{value}</dd>
                                    </div>
                                ))}
                            </dl>
                            <div className="mt-auto flex flex-wrap items-center gap-1.5">
                                <DecideButtons href={`${w.url}/decide`} item={`${w.type}:${w.id}`} />
                                <Link href={w.url} className="btn-outline btn-xs">{t('Open')}</Link>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
