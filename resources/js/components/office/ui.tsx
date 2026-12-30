import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { SignaturePad } from '@/components/office/signature';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Approval, ApprovalStep, Attachment, Paginated } from '@/types/office';

export function PageHeader({
    title,
    subtitle,
    icon,
    back,
    badge,
    children,
}: {
    title: string;
    subtitle?: string;
    icon: IconName;
    back?: string;
    badge?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="page-heading mb-6">
            <Head title={title} />
            <div className="icon-tile">
                <Icon name={icon} size={20} />
            </div>
            <div className="min-w-0">
                <div className="page-title-row">
                    <h1 className="page-title">{title}</h1>
                    {badge}
                </div>
                {subtitle && <p className="page-subtitle">{subtitle}</p>}
            </div>
            {(back || children) && (
                <div className="page-header-actions flex-wrap">
                    {back && (
                        <Link
                            href={back}
                            className="page-back"
                            aria-label={t('Back')}
                        >
                            <Icon name="ArrowLeft" size={18} />
                        </Link>
                    )}
                    {children}
                </div>
            )}
        </div>
    );
}

export function Panel({
    title,
    icon,
    actions,
    children,
    className,
}: {
    title: string;
    icon: IconName;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('card', className)}>
            <div className="card-header">
                <h2 className="card-title">
                    <span className="icon-tile">
                        <Icon name={icon} size={18} />
                    </span>
                    {title}
                </h2>
                {actions}
            </div>
            {children}
        </section>
    );
}

export function StatTile({
    name,
    value,
    icon,
    href,
}: {
    name: string;
    value: ReactNode;
    icon: IconName;
    href?: string;
}) {
    const body = (
        <>
            <div className="min-w-0 flex-1">
                <p className="stat-label">{name}</p>
                <p className="stat-value">{value}</p>
            </div>
            <div className="stat-icon">
                <Icon name={icon} size={22} />
            </div>
        </>
    );

    return href ? (
        <Link
            href={href}
            className="stat-card min-h-0! transition hover:border-(--o-primary)!"
        >
            {body}
        </Link>
    ) : (
        <div className="stat-card min-h-0!">{body}</div>
    );
}

const tones: Record<string, string> = {
    warning: 'paused to_pay pending submitted planning on_hold review partial contacted qualified repair high proposal draft medium at_risk late no_check_out partly_received shared expected reported poor damaged choosing shortlisted behind ending not_checked waiting prospect scheduled',
    danger: 'declined off_track bug rejected overdue lost urgent retired expired absent returned missing broken no_show no strong_no not_moving failed wrong_password wrong_code deleted blocked incident bounced',
    gray: 'credited replaced cancelled archived todo low inactive day_off none disposed closed viewer withdrawn signed_out terminated spam skipped by_hand unsubscribed',
    success:
        'signed_in created passed approved paid done completed won received available active sent accepted assigned present working fulfilled found new good on_track signed published hired held yes strong_yes moving finished checked resolved converted sent_out answered',
};

export function Status({ value }: { value: string }) {
    const tone =
        Object.keys(tones).find((k) => tones[k].split(' ').includes(value)) ??
        'info';

    return <span className={`badge badge-${tone}`}>{label(value)}</span>;
}

export type Column<T> = {
    label: string;
    icon?: IconName;
    cell: (row: T) => ReactNode;
    className?: string;
};

export function DataTable<T extends { id: number | string }>({
    columns,
    rows,
    empty,
    icon = 'Tray',
}: {
    columns: Column<T>[];
    rows: T[];
    empty: string;
    icon?: IconName;
}) {
    return (
        <div className="re-table-wrap">
            <div className="overflow-x-auto">
                <table className="re-table">
                    <thead>
                        <tr>
                            {columns.map((c) => (
                                <th key={c.label} className={c.className}>
                                    <span className="table-col">
                                        {c.icon && (
                                            <Icon
                                                name={c.icon}
                                                size={14}
                                                className="table-icon"
                                            />
                                        )}
                                        <span
                                            className={
                                                c.label === 'Actions'
                                                    ? 'sr-only'
                                                    : undefined
                                            }
                                        >
                                            {t(c.label)}
                                        </span>
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={row.id}>
                                {columns.map((c) => (
                                    <td key={c.label} className={c.className}>
                                        {c.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={columns.length}>
                                    <Empty message={empty} icon={icon} />
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function Empty({
    message,
    icon = 'Tray',
}: {
    message: string;
    icon?: IconName;
}) {
    return (
        <div className="table-empty py-8 text-center">
            <Icon name={icon} size={32} className="table-empty-icon" />
            <div className="table-empty-message">{message}</div>
        </div>
    );
}

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page < 2) {
        return null;
    }

    return (
        <nav
            aria-label={t('Pages')}
            className="mt-4 flex flex-wrap justify-end gap-1.5"
        >
            {page.links.map((l, i) => {
                const arrow =
                    i === 0
                        ? 'CaretLeft'
                        : i === page.links.length - 1
                          ? 'CaretRight'
                          : null;
                const body = arrow ? (
                    <Icon
                        name={arrow}
                        label={t(i === 0 ? 'Previous page' : 'Next page')}
                    />
                ) : (
                    l.label
                );

                return l.url ? (
                    <Link
                        key={i}
                        href={l.url}
                        preserveScroll
                        className={cn('page-btn', l.active && 'active')}
                    >
                        {body}
                    </Link>
                ) : (
                    <span key={i} className="page-btn opacity-40">
                        {body}
                    </span>
                );
            })}
        </nav>
    );
}

export function Tabs<K extends string>({
    items,
    active,
    onChange,
    name,
    className,
}: {
    items: { key: K; label: string; icon?: IconName }[];
    active: K;
    onChange: (key: K) => void;
    name: string;
    className?: string;
}) {
    return (
        <div className={cn('tabs', className)} role="tablist" aria-label={name}>
            {items.map((item) => (
                <button
                    key={item.key}
                    type="button"
                    role="tab"
                    aria-selected={active === item.key}
                    className="tab"
                    onClick={() => onChange(item.key)}
                >
                    {item.icon && <Icon name={item.icon} size={14} />}
                    {t(item.label)}
                </button>
            ))}
        </div>
    );
}

export function Avatar({
    name,
    online,
    size = 32,
}: {
    name: string;
    online?: boolean;
    size?: number;
}) {
    const initials = name
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');

    return (
        <span
            title={name}
            aria-hidden="true"
            style={{ width: size, height: size, fontSize: size * 0.36 }}
            className="relative inline-grid shrink-0 place-items-center rounded-full bg-(--o-primary-light) font-semibold text-(--o-primary-dark)"
        >
            {initials}
            {online && (
                <span className="absolute right-0 bottom-0 size-2.5 rounded-full border-2 border-white bg-green-500" />
            )}
        </span>
    );
}

export function Modal({
    open,
    onClose,
    title,
    subtitle,
    children,
    wide,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    subtitle?: string;
    children: ReactNode;
    wide?: boolean;
}) {
    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent
                aria-describedby={subtitle ? undefined : ''}
                className={cn(
                    'max-h-[90vh] gap-0 overflow-y-auto rounded-3xl p-6',
                    wide ? 'sm:max-w-3xl' : 'sm:max-w-lg',
                )}
            >
                <DialogTitle className="modal-title mt-0! pr-8">
                    {title}
                </DialogTitle>
                {subtitle && (
                    <DialogDescription className="modal-subtitle">
                        {subtitle}
                    </DialogDescription>
                )}
                <div className="mt-5">{children}</div>
            </DialogContent>
        </Dialog>
    );
}

/** For buttons without form fields to put a message under. */
export const showErrors = (errors: Record<string, string>) =>
    Object.values(errors).forEach((message) => toast.error(message));

/** Sends a request on click. With `confirm`, asks first. */
export function ActionButton({
    href,
    method = 'post',
    data = {},
    icon,
    children,
    confirm,
    variant = 'outline',
    title,
    good,
}: {
    href: string;
    method?: 'post' | 'put' | 'delete';
    data?: Record<string, string | number | boolean | null>;
    icon?: IconName;
    children?: ReactNode;
    confirm?: string;
    variant?: 'outline' | 'primary' | 'danger';
    title?: string;
    /** The question is about something welcome, so it is not asked in red. */
    good?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const send = () =>
        router[method === 'delete' ? 'post' : method](
            href,
            method === 'delete' ? { ...data, _method: 'delete' } : data,
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onError: showErrors,
                onFinish: () => {
                    setBusy(false);
                    setOpen(false);
                },
            },
        );

    return (
        <>
            <button
                type="button"
                disabled={busy}
                title={title}
                aria-label={children ? undefined : title}
                onClick={() => (confirm ? setOpen(true) : send())}
                className={`btn-${variant} btn-xs`}
            >
                {icon && <Icon name={icon} size={14} />}
                {children}
            </button>
            {confirm && (
                <Modal
                    open={open}
                    onClose={() => setOpen(false)}
                    title={t('Please confirm')}
                    subtitle={confirm}
                >
                    <div className="modal-footer mt-0!">
                        <button
                            type="button"
                            className="btn-outline"
                            onClick={() => setOpen(false)}
                        >
                            {t(good ? 'Not yet' : 'Keep it')}
                        </button>
                        <button
                            type="button"
                            className={good ? 'btn-primary' : 'btn-danger'}
                            disabled={busy}
                            onClick={send}
                        >
                            {t('Yes, continue')}
                        </button>
                    </div>
                </Modal>
            )}
        </>
    );
}

export function FileLinks({ files }: { files: Attachment[] }) {
    return (
        <>
            {files.map((f) => (
                <a
                    key={f.id}
                    href={`/office/attachments/${f.id}`}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex max-w-full items-center gap-1.5 text-(--o-primary-dark) hover:underline"
                >
                    <Icon name="Paperclip" />
                    <span className="truncate">{f.name}</span>
                </a>
            ))}
        </>
    );
}

export function Decision({ approvals, steps = [] }: { approvals: Approval[]; steps?: ApprovalStep[] }) {
    const current = steps.findIndex((s) => s.status === 'current');

    return (
        <>
            {approvals.map((a) => (
                <p key={a.id} className="mt-1 text-xs text-(--o-muted)">
                    {[a.level && a.level !== 'Approval' && a.level, a.decider.name].filter(Boolean).join(', ')}
                    {a.comment && `: ${a.comment}`}
                </p>
            ))}
            {current >= 0 && steps.length > 1 && (
                <p className="mt-1 text-xs text-(--o-muted)">{t('Level :at of :all, waits for: :who', { at: current + 1, all: steps.length, who: steps[current].name })}</p>
            )}
        </>
    );
}

/** Approve and reject, for whoever decides on the level the request has reached. Everybody else sees nothing. */
export function DecideButtons({ href, item, seen }: { href: string; item: string; seen?: string }) {
    const [open, setOpen] = useState<'approve' | 'reject' | null>(null);
    const mine = usePage().props.auth.approvals?.[item];

    if (!mine) {
        return null;
    }

    return (
        <span className="inline-flex gap-1.5">
            {mine.signature ? (
                <button type="button" className="btn-primary btn-xs" onClick={() => setOpen('approve')}>
                    <Icon name="PenNib" size={14} />
                    {t('Approve and sign')}
                </button>
            ) : (
                <ActionButton href={href} data={{ approve: true, seen: seen ?? null }} icon="Check" variant="primary">
                    {t('Approve')}
                </ActionButton>
            )}
            <button type="button" className="btn-outline btn-xs" onClick={() => setOpen('reject')}>
                <Icon name="X" size={14} />
                {t('Reject')}
            </button>
            <Modal open={!!open} onClose={() => setOpen(null)} title={open === 'approve' ? t('Approve and sign') : t('Reject request')}>
                <DecideForm href={href} approve={open === 'approve'} seen={seen} onDone={() => setOpen(null)} />
            </Modal>
        </span>
    );
}

function DecideForm({ href, approve, seen, onDone }: { href: string; approve: boolean; seen?: string; onDone: () => void }) {
    const form = useForm({ approve, comment: '', signature: '', seen: seen ?? null });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <form
            className="text-left"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(href, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            {approve && <SignaturePad value={form.data.signature} onChange={(v) => form.setData('signature', v)} label={t('Your signature')} />}
            <label className="mt-3 block">
                <span className="form-label">{approve ? t('Comment') : t('Reason')}</span>
                <textarea className="form-textarea" rows={approve ? 2 : 3} maxLength={1000} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
            </label>
            {Object.values(errors).map((e) => (
                <p key={e} role="alert" className="mt-2 text-xs text-(--o-danger)">{e}</p>
            ))}
            <div className="modal-footer">
                <button type="submit" className={approve ? 'btn-primary' : 'btn-danger'} disabled={form.processing || (approve && !form.data.signature)}>
                    {approve ? t('Approve and sign') : t('Reject')}
                </button>
            </div>
        </form>
    );
}
