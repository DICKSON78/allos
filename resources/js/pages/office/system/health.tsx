import { usePoll } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { SystemNav } from '@/components/office/system';
import { ActionButton, DataTable, PageHeader, Panel } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

type Check = { name: string; state: 'good' | 'warning' | 'failed'; value: string; hint: string | null };
type Failed = { id: number; name: string; error: string; failed_at: string };

const looks: Record<Check['state'], { icon: IconName; color: string; word: string }> = {
    good: { icon: 'CheckCircle', color: 'text-green-600', word: 'Good' },
    warning: { icon: 'WarningCircle', color: 'text-amber-600', word: 'Look at this' },
    failed: { icon: 'XCircle', color: 'text-(--o-danger)', word: 'Not working' },
};

export default function Health({ checks, failed }: { checks: Check[]; failed: Failed[] }) {
    usePoll(30000);
    const bad = checks.filter((c) => c.state === 'failed').length;
    const odd = checks.filter((c) => c.state === 'warning').length;

    return (
        <>
            <PageHeader
                title={t('System')}
                subtitle={bad ? t('Not working: :count', { count: bad }) : odd ? t('Everything runs. To look at: :count', { count: odd }) : t('Everything is in order')}
                icon="HardDrives"
            />
            <SystemNav />
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('Health')} icon="Heartbeat">
                    <ul className="divide-y divide-(--o-border)">
                        {checks.map((c) => (
                            <li key={c.name} className="flex items-start gap-3 py-3">
                                <Icon name={looks[c.state].icon} size={22} label={t(looks[c.state].word)} className={looks[c.state].color} />
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap justify-between gap-x-4">
                                        <span className="font-medium">{t(c.name)}</span>
                                        <span className="text-(--o-muted) wrap-anywhere">{c.value}</span>
                                    </div>
                                    {c.hint && <p className="mt-0.5 text-xs text-(--o-muted)">{t(c.hint)}</p>}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('Failed background work')} icon="ArrowClockwise">
                    <DataTable
                        rows={failed}
                        icon="CheckCircle"
                        empty={t('Nothing failed.')}
                        columns={[
                            {
                                label: 'Work',
                                cell: (j) => (
                                    <>
                                        <span className="font-medium">{j.name}</span>
                                        <span className="block text-xs text-(--o-muted) wrap-anywhere">{j.error}</span>
                                        <span className="block text-xs text-(--o-muted)">{formatDateTime(j.failed_at.replace(' ', 'T'))}</span>
                                    </>
                                ),
                            },
                            {
                                label: 'Actions',
                                cell: (j) => (
                                    <div className="flex justify-end gap-2">
                                        <ActionButton href={`/office/system/jobs/${j.id}/retry`} icon="ArrowClockwise">{t('Try again')}</ActionButton>
                                        <ActionButton href={`/office/system/jobs/${j.id}`} method="delete" icon="Trash" title={t('Remove')} confirm={t('Remove this work without doing it?')} />
                                    </div>
                                ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}
