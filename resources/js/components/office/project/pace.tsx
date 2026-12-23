import { Progress } from '@/components/office/project/parts';
import { Avatar, Panel, Status } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Person, Task } from '@/types/office';

export type Pace = {
    state: string | null;
    reason: string | null;
    done: number;
    all: number;
    late: number;
    week: number;
    expected: number | null;
    last: string | null;
};

export const percent = (done: number, all: number) =>
    all ? Math.floor((done / all) * 100) : 0;

/** One line above every view of the project: how far the work is, and whether it moves. */
export function PaceBar({ pace: p }: { pace: Pace }) {
    if (p.all === 0) {
        return null;
    }

    const showTime = p.expected !== null && p.state !== null && p.state !== 'finished';

    return (
        <section className="card mb-5 py-4!" aria-label={t('Progress')}>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                <strong className="text-xl tabular-nums">
                    {percent(p.done, p.all)}%
                </strong>
                {p.state && <Status value={p.state} />}
                <span>{p.reason && t(p.reason)}</span>
                <span className="text-(--o-muted) sm:ml-auto">
                    {t(':done of :all tasks done', { done: p.done, all: p.all })}
                </span>
            </div>
            <div className="relative mt-3">
                <div className="h-2.5 overflow-hidden rounded-full bg-(--o-tint)">
                    <div
                        className="h-full rounded-full bg-(--o-primary)"
                        style={{ width: `${(p.done / p.all) * 100}%` }}
                    />
                </div>
                {showTime && (
                    <span
                        aria-hidden="true"
                        className="absolute -top-1 h-4.5 w-0.5 rounded bg-[#17233f]"
                        style={{ left: `min(${p.expected}%, calc(100% - 2px))` }}
                    />
                )}
            </div>
            <p className="mt-2.5 flex flex-wrap gap-x-5 gap-y-1 text-xs text-(--o-muted)">
                {showTime && (
                    <span className="inline-flex items-center gap-1.5">
                        <span className="h-3 w-0.5 rounded bg-[#17233f]" />
                        {t('Time used: :n%', { n: p.expected ?? 0 })}
                    </span>
                )}
                <span>{t('Finished in 7 days: :n', { n: p.week })}</span>
                <span className={p.late > 0 ? 'font-medium text-(--o-danger)' : undefined}>
                    {t('Late: :n', { n: p.late })}
                </span>
                {p.last && (
                    <span>{t('Last change: :date', { date: formatDate(p.last) })}</span>
                )}
            </p>
        </section>
    );
}

/** What each person was given, and how much of it is ticked. */
export function PeopleProgress({
    tasks,
    members,
    onOpen,
}: {
    tasks: Task[];
    members: Person[];
    onOpen: (id: string) => void;
}) {
    const today = isoDate();
    const rows = [
        ...members.map((m) => ({ id: String(m.id), name: m.name, tasks: tasks.filter((x) => x.assignee_id === m.id) })),
        { id: 'none', name: t('Nobody yet'), tasks: tasks.filter((x) => !x.assignee_id) },
    ]
        .filter((r) => r.tasks.length > 0)
        .map((r) => {
            const done = r.tasks.filter((x) => x.status === 'done');

            return {
                ...r,
                done: done.length,
                now: r.tasks.filter((x) => ['in_progress', 'review'].includes(x.status)).length,
                late: r.tasks.filter((x) => x.status !== 'done' && x.due_on && x.due_on < today).length,
                last: done.map((x) => x.completed_at ?? '').sort().at(-1),
            };
        });

    return (
        <Panel title={t('Who has done what')} icon="UsersThree">
            {rows.length === 0 && (
                <p className="text-(--o-muted)">{t('No tasks yet.')}</p>
            )}
            <ul className="divide-y divide-(--o-border)">
                {rows.map((r) => (
                    <li key={r.id}>
                        <button
                            type="button"
                            className="group flex w-full items-center gap-3 py-3 text-left"
                            onClick={() => onOpen(r.id)}
                        >
                            <Avatar name={r.name} />
                            <span className="min-w-0 flex-1">
                                <span className="mb-1.5 flex justify-between gap-3">
                                    <span className="truncate font-medium group-hover:text-(--o-primary)">
                                        {r.name}
                                    </span>
                                    <span className="shrink-0 tabular-nums">
                                        {r.done}/{r.tasks.length} ·{' '}
                                        {percent(r.done, r.tasks.length)}%
                                    </span>
                                </span>
                                <Progress done={r.done} all={r.tasks.length} />
                                <span className="mt-1.5 flex flex-wrap gap-x-4 text-xs text-(--o-muted)">
                                    <span>{t('Working on: :n', { n: r.now })}</span>
                                    {r.late > 0 && (
                                        <span className="font-medium text-(--o-danger)">
                                            {t('Late: :n', { n: r.late })}
                                        </span>
                                    )}
                                    {r.last && (
                                        <span>
                                            {t('Last finished: :date', { date: formatDate(r.last) })}
                                        </span>
                                    )}
                                </span>
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
