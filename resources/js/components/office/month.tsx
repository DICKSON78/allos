import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type MonthEntry = {
    key: string;
    /** YYYY-MM-DD, both ends included */
    from: string;
    to: string;
    text: string;
    href?: string;
    tone: 'meeting' | 'leave' | 'task';
};

const tones = {
    meeting: 'bg-(--o-primary-light) text-(--o-primary-dark)',
    leave: 'bg-amber-100 text-amber-800',
    task: 'bg-(--o-tint) text-(--o-text)',
};

const iso = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

export function shiftMonth(month: string, by: number): string {
    const [y, m] = month.split('-').map(Number);

    return iso(new Date(y, m - 1 + by, 1)).slice(0, 7);
}

export function MonthNav({
    month,
    onChange,
}: {
    month: string;
    onChange: (month: string) => void;
}) {
    const [y, m] = month.split('-').map(Number);

    return (
        <div className="flex items-center gap-2">
            <button
                type="button"
                className="page-btn"
                aria-label={t('Previous month')}
                onClick={() => onChange(shiftMonth(month, -1))}
            >
                <Icon name="CaretLeft" />
            </button>
            <span className="min-w-36 text-center font-semibold">
                {new Date(y, m - 1).toLocaleDateString('en-GB', {
                    month: 'long',
                    year: 'numeric',
                })}
            </span>
            <button
                type="button"
                className="page-btn"
                aria-label={t('Next month')}
                onClick={() => onChange(shiftMonth(month, 1))}
            >
                <Icon name="CaretRight" />
            </button>
        </div>
    );
}

export function MonthGrid({
    month,
    entries,
}: {
    month: string;
    entries: MonthEntry[];
}) {
    const [y, m] = month.split('-').map(Number);
    const offset = (new Date(y, m - 1, 1).getDay() + 6) % 7;
    const cells = Math.ceil((offset + new Date(y, m, 0).getDate()) / 7) * 7;
    const days = Array.from({ length: cells }, (_, i) =>
        iso(new Date(y, m - 1, 1 - offset + i)),
    );
    const today = iso(new Date());

    return (
        <div className="overflow-x-auto rounded-(--o-radius-card) border border-(--o-border) bg-white">
            <div className="grid min-w-[720px] grid-cols-7">
                {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => (
                    <div
                        key={d}
                        className="border-b border-(--o-border) bg-(--o-tint) px-3 py-2.5 text-xs font-semibold text-(--o-muted)"
                    >
                        {t(d)}
                    </div>
                ))}
                {days.map((day, i) => (
                    <div
                        key={day}
                        className={cn(
                            'min-h-28 min-w-0 border-(--o-border) p-1.5',
                            i % 7 < 6 && 'border-r',
                            i < cells - 7 && 'border-b',
                            !day.startsWith(month) && 'bg-(--o-bg) opacity-60',
                        )}
                    >
                        <span
                            className={cn(
                                'mb-1 inline-grid size-6 place-items-center rounded-full text-xs',
                                day === today &&
                                    'bg-(--o-primary) font-semibold text-white',
                            )}
                        >
                            {Number(day.slice(-2))}
                        </span>
                        <div className="space-y-1">
                            {entries
                                .filter((e) => e.from <= day && e.to >= day)
                                .map((e) => {
                                    const css = cn(
                                        'block truncate rounded-md px-1.5 py-1 text-xs',
                                        tones[e.tone],
                                    );

                                    return e.href ? (
                                        <Link
                                            key={e.key}
                                            href={e.href}
                                            title={e.text}
                                            className={cn(css, 'hover:underline')}
                                        >
                                            {e.text}
                                        </Link>
                                    ) : (
                                        <span
                                            key={e.key}
                                            title={e.text}
                                            className={css}
                                        >
                                            {e.text}
                                        </span>
                                    );
                                })}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
