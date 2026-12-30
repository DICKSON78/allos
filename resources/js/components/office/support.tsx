import { Link } from '@inertiajs/react';
import { useRef } from 'react';
import { Icon } from '@/components/icon';
import { SubNav } from '@/components/office/sub-nav';
import { DataTable, Status } from '@/components/office/ui';
import type { Column } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Person } from '@/types/office';

export type Clock = { respond_by: string; resolve_by: string; next: 'answer' | 'solution' | null; by: string | null; late: boolean; soon: boolean; answered_in_time: boolean | null; solved_in_time: boolean | null };
export type TicketRow = { id: number; number: string; subject: string; name: string; kind: string; priority: string; channel: string; status: string; rating: number | null; client: Person | null; assignee: Person | null; last_message_at: string | null; clock: Clock };

export const SupportNav = () => (
    <SubNav
        name="Support"
        pages={[
            { path: '/office/support', label: 'Tickets', icon: 'Ticket' },
            { path: '/office/support/report', label: 'Report', icon: 'ChartLineUp', can: 'support.manage' },
            { path: '/office/support/settings', label: 'Settings', icon: 'GearSix', can: 'support.manage' },
        ]}
    />
);

/** "3 days", "5 h" or "20 min" to a moment, or since it. */
export function span(to: string): string {
    const minutes = Math.round(Math.abs(new Date(to).getTime() - Date.now()) / 60000);

    return minutes < 60 ? t(':n min', { n: minutes }) : minutes < 2880 ? t(':n h', { n: Math.round(minutes / 60) }) : t(':n days', { n: Math.round(minutes / 1440) });
}

/** What has to happen next, and by when. */
export function Due({ clock, status }: { clock: Clock; status: string }) {
    if (!clock.by) {
        return <span className="text-(--o-muted)">{status === 'waiting' ? t('Stands still') : '–'}</span>;
    }

    return (
        <span className={cn('inline-flex items-center gap-1.5 whitespace-nowrap', clock.late ? 'font-medium text-(--o-danger)' : clock.soon && 'font-medium text-amber-700')} title={formatDateTime(clock.by)}>
            <Icon name={clock.late ? 'WarningCircle' : 'Clock'} size={14} />
            {t(clock.late ? ':what is :time late' : ':what in :time', { what: t(clock.next === 'answer' ? 'Answer' : 'Solution'), time: span(clock.by) })}
        </span>
    );
}

export function Stars({ value }: { value: number }) {
    return (
        <span className="inline-flex text-(--o-primary)" role="img" aria-label={t(':n of 5 stars', { n: value })}>
            {[1, 2, 3, 4, 5].map((n) => <Icon key={n} name="Star" size={16} weight={n <= value ? 'fill' : 'regular'} />)}
        </span>
    );
}

export function TicketTable({ tickets, empty, short }: { tickets: TicketRow[]; empty: string; short?: boolean }) {
    const columns: (Column<TicketRow> | false)[] = [
        {
            label: 'Ticket',
            cell: (r) => (
                <span className="block max-w-md min-w-48">
                    <Link href={`/office/support/${r.id}`} className="font-medium break-words text-(--o-primary-dark) hover:underline">{r.subject}</Link>
                    <span className="block text-xs text-(--o-muted)">{[r.number, label(r.kind), !short && label(r.channel)].filter(Boolean).join(' · ')}</span>
                </span>
            ),
        },
        !short && { label: 'From', cell: (r) => <>{r.client?.name ?? <span className="text-(--o-muted)">{t('Unknown sender')}</span>}<span className="block text-xs text-(--o-muted)">{r.name !== r.client?.name && r.name}</span></> },
        { label: 'Priority', cell: (r) => <Status value={r.priority} /> },
        { label: 'Status', cell: (r) => <Status value={r.status} /> },
        !short && { label: 'Next', cell: (r) => (r.rating ? <Stars value={r.rating} /> : <Due clock={r.clock} status={r.status} />) },
        { label: 'Responsible', cell: (r) => r.assignee?.name ?? <span className="text-(--o-muted)">{t('Nobody')}</span> },
    ];

    return <DataTable rows={tickets} empty={empty} icon="Ticket" columns={columns.filter((c) => c !== false)} />;
}

/** Bar for the support hours of one month. */
export function HoursBar({ month }: { month: { included: number; carried: number; used: number; extra: number } }) {
    const free = month.included + month.carried;
    const share = free ? (month.used / free) * 100 : 0;
    const h = (m: number) => Math.round(m / 6) / 10;

    return (
        <div>
            <p className="flex justify-between gap-3">
                <span>{t(':used of :free hours', { used: h(month.used), free: h(free) })}</span>
                <span className={cn('tabular-nums', share >= 100 && 'font-medium text-(--o-danger)')}>{Math.round(share)}%</span>
            </p>
            <div className="mt-1.5 h-2.5 rounded-[4px] bg-[#e9eff7]">
                <div className={cn('h-2.5 rounded-[4px]', share >= 100 ? 'bg-(--o-danger)' : 'bg-(--o-primary)')} style={{ width: `${Math.min(share, 100)}%` }} />
            </div>
            {(month.carried > 0 || month.extra > 0) && (
                <p className="mt-1.5 text-xs text-(--o-muted)">{[month.carried > 0 && t(':n hours came from the month before', { n: h(month.carried) }), month.extra > 0 && t(':n hours are above the contract', { n: h(month.extra) })].filter(Boolean).join(' · ')}</p>
            )}
        </div>
    );
}

/** More than one file at a time, with a cross at each. */
export function FilePicker({ files, onChange, accept }: { files: File[]; onChange: (files: File[]) => void; accept?: string }) {
    const input = useRef<HTMLInputElement>(null);

    return (
        <div className="flex min-w-0 flex-wrap items-center gap-2 text-xs">
            <button type="button" className="btn-outline btn-xs" onClick={() => input.current?.click()}><Icon name="Paperclip" size={14} /> {t('Add files')}</button>
            <input ref={input} type="file" multiple accept={accept} className="hidden" aria-label={t('Add files')} onChange={(e) => { onChange([...files, ...Array.from(e.target.files ?? [])].slice(0, 10)); e.target.value = ''; }} />
            {files.map((f, i) => (
                <span key={`${f.name}${i}`} className="inline-flex max-w-full items-center gap-1.5 rounded-full bg-(--o-tint) px-3 py-1">
                    <span className="truncate">{f.name}</span>
                    <button type="button" aria-label={t('Remove :name', { name: f.name })} onClick={() => onChange(files.filter((_, n) => n !== i))}><Icon name="X" size={12} /></button>
                </span>
            ))}
        </div>
    );
}
