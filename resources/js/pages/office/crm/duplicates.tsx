import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, Empty, PageHeader, Panel, Status, showErrors } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Row = { id: number; name: string; organization: string | null; email: string | null; phone: string | null; status: string; owner: string | null; created_at: string; has: Record<string, number> };
type Group = { why: string; rows: Row[] };
const reasons: Record<string, string> = { email: 'The same email', phone: 'The same phone number', name: 'The same name' };

export default function Duplicates({ on, groups, total }: { on: 'client' | 'lead'; groups: Group[]; total: number }) {
    return (
        <>
            <PageHeader title={t('Duplicates')} subtitle={t('Records that look alike. Choose which one stays; everything of the others goes to it.')} icon="Copy">
                <nav className="tabs" aria-label={t('Kind')}>
                    <Link href="/office/crm/duplicates" className="tab" aria-pressed={on === 'client'}>{t('Clients')}</Link>
                    <Link href="/office/crm/duplicates?on=lead" className="tab" aria-pressed={on === 'lead'}>{t('Leads')}</Link>
                </nav>
            </PageHeader>
            <SalesNav />
            {groups.length === 0 && <div className="card"><Empty icon="CheckCircle" message={t('Nothing looks alike.')} /></div>}
            <div className="grid gap-5">
                {groups.map((g) => <Pair key={g.rows.map((r) => r.id).join('-')} on={on} group={g} />)}
            </div>
            {total > groups.length && <p className="mt-4 text-sm text-(--o-muted)">{t(':n more come after these.', { n: total - groups.length })}</p>}
        </>
    );
}

function Pair({ on, group }: { on: 'client' | 'lead'; group: Group }) {
    // The one with the most behind it is most likely the right one.
    const [keep, setKeep] = useState(() => [...group.rows].sort((a, b) => weight(b) - weight(a) || a.id - b.id)[0].id);
    const main = group.rows.find((r) => r.id === keep)!;

    return (
        <Panel
            title={t(reasons[group.why] ?? 'Alike')}
            icon="Copy"
            actions={<button type="button" className="btn-outline btn-xs" onClick={() => router.post('/office/crm/duplicates/different', { on, ids: group.rows.map((r) => r.id) }, { preserveScroll: true, onError: showErrors })}>{t('These are different')}</button>}
        >
            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {group.rows.map((r) => (
                    <div key={r.id} className={cn('flex flex-col rounded-2xl border p-4', r.id === keep ? 'border-(--o-primary) bg-(--o-tint)' : 'border-(--o-border)')}>
                        <label className="flex cursor-pointer items-start gap-2.5">
                            <input type="radio" name={`k${group.rows[0].id}${group.why}`} className="mt-1 accent-(--o-primary)" checked={r.id === keep} onChange={() => setKeep(r.id)} />
                            <span className="min-w-0"><strong className="font-semibold break-words">{r.organization || r.name}</strong><span className="block text-xs text-(--o-muted)">{t(r.id === keep ? 'Stays' : 'Goes into the other one')}</span></span>
                        </label>
                        <dl className="mt-3 flex-1 space-y-1 text-sm break-words">
                            {[r.organization ? r.name : null, r.email, r.phone, r.owner].filter(Boolean).map((v) => <dd key={v}>{v}</dd>)}
                            <dd className="text-xs text-(--o-muted)">{[t('Added :date', { date: formatDate(r.created_at) }), ...Object.entries(r.has).map(([k, n]) => `${label(k)}: ${n}`)].join(' · ')}</dd>
                        </dl>
                        <div className="mt-3 flex items-center justify-between gap-2">
                            <Status value={r.status} />
                            {r.id === keep ? (
                                <Link href={`/office/${on}s/${r.id}`} className="text-xs font-medium text-(--o-primary-dark) hover:underline">{t('Open')}</Link>
                            ) : (
                                <ActionButton
                                    href="/office/crm/duplicates/merge"
                                    data={{ on, keep, gone: r.id }}
                                    icon="Check"
                                    confirm={t('Move everything of ":from" (no. :a) to ":to" (no. :b), and remove ":from"? This cannot be undone.', { from: r.organization || r.name, to: main.organization || main.name, a: r.id, b: main.id })}
                                >
                                    {t('Put together')}
                                </ActionButton>
                            )}
                        </div>
                    </div>
                ))}
            </div>
        </Panel>
    );
}

const weight = (r: Row) => Object.values(r.has).reduce((n, x) => n + x, 0);
