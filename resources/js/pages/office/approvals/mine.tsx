import { Link } from '@inertiajs/react';
import { ApprovalsNav } from '@/components/office/approvals';
import { Empty, PageHeader } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Item = { type: string; id: number; label: string; url: string; created_at: string; steps: { id: number; name: string; status: string; people: string[] }[] };

export default function MyRequests({ items }: { items: Item[] }) {
    return (
        <>
            <PageHeader title={t('My requests')} subtitle={t('Where each of them is now')} icon="PaperPlaneTilt" />
            <ApprovalsNav />
            {items.length === 0 ? (
                <div className="card"><Empty icon="CheckCircle" message={t('None of your requests is waiting.')} /></div>
            ) : (
                <ul className="grid gap-4">
                    {items.map((i) => (
                        <li key={i.url} className="card p-5!">
                            <Link href={i.url} className="text-base font-semibold hover:underline">{i.label}</Link>
                            <span className="ml-2 text-xs text-(--o-muted)">{formatDateTime(i.created_at)}</span>
                            <ol className="mt-3 flex flex-wrap gap-2">
                                {i.steps.map((s, n) => (
                                    <li key={s.id} className={cn('rounded-xl border px-3.5 py-2', s.status === 'current' ? 'border-(--o-primary) bg-(--o-primary-light)' : 'border-(--o-border)')}>
                                        <span className="block font-medium">{n + 1}. {s.name}</span>
                                        <span className="text-xs text-(--o-muted)">{s.status === 'current' ? s.people.slice(0, 3).join(', ') || t('Nobody can decide now') : s.status === 'approved' ? t('Approved') : t('Later')}</span>
                                    </li>
                                ))}
                            </ol>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
