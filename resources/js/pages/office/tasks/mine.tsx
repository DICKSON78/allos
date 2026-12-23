import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { taskStatuses } from '@/components/office/project/fields';
import { percent } from '@/components/office/project/pace';
import { ProjectNav, Progress } from '@/components/office/project/parts';
import { Tick, setTaskStatus } from '@/components/office/project/tick';
import { Empty, PageHeader, Status, showErrors } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Task } from '@/types/office';

type MyTask = Task & {
    can_tick: boolean;
    checklist: { id: number; title: string; done: boolean }[];
};
type MyProject = {
    id: number;
    name: string;
    key: string;
    all: number;
    done: number;
    late: number;
    week: number;
};

const views = [
    ['assigned', 'Assigned to me'],
    ['created', 'Created by me'],
    ['following', 'Followed by me'],
];

export default function MyTasks({
    tasks,
    view,
    progress,
}: {
    tasks: MyTask[];
    view: string;
    progress: MyProject[];
}) {
    const today = isoDate();
    const week = isoDate(7);
    const open = tasks.filter((x) => x.status !== 'done');
    const groups: [string, MyTask[]][] = [
        ['Late', open.filter((x) => x.due_on && x.due_on < today)],
        ['Today', open.filter((x) => x.due_on === today)],
        [
            'Next 7 days',
            open.filter((x) => x.due_on && x.due_on > today && x.due_on <= week),
        ],
        ['Later', open.filter((x) => !x.due_on || x.due_on > week)],
        ['Finished this week', tasks.filter((x) => x.status === 'done')],
    ];

    return (
        <>
            <PageHeader
                title={t('My tasks')}
                subtitle={t('Tick a task when it is finished')}
                icon="ListChecks"
            />
            <ProjectNav />
            {progress.length > 0 && (
                <div className="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {progress.map((p) => (
                        <Link
                            key={p.id}
                            href={`/office/projects/${p.id}`}
                            className="card block py-4! transition hover:border-(--o-primary)!"
                        >
                            <span className="mb-2 flex justify-between gap-3">
                                <span className="truncate font-semibold">
                                    {p.name}
                                </span>
                                <span className="shrink-0 font-semibold tabular-nums">
                                    {percent(p.done, p.all)}%
                                </span>
                            </span>
                            <Progress done={p.done} all={p.all} />
                            <span className="mt-2 flex flex-wrap gap-x-4 text-xs text-(--o-muted)">
                                <span>
                                    {t(':done of my :all tasks done', {
                                        done: p.done,
                                        all: p.all,
                                    })}
                                </span>
                                {p.late > 0 && (
                                    <span className="font-medium text-(--o-danger)">
                                        {t('Late: :n', { n: p.late })}
                                    </span>
                                )}
                            </span>
                        </Link>
                    ))}
                </div>
            )}
            <nav className="tabs mb-4" aria-label={t('Which tasks')}>
                {views.map(([key, name]) => (
                    <Link
                        key={key}
                        href={`/office/my-tasks?view=${key}`}
                        className="tab"
                        aria-pressed={view === key}
                    >
                        {t(name)}
                    </Link>
                ))}
            </nav>
            {tasks.length === 0 && (
                <div className="card">
                    <Empty icon="ListChecks" message={t('No open tasks here.')} />
                </div>
            )}
            <div className="grid gap-5">
                {groups
                    .filter(([, items]) => items.length > 0)
                    .map(([name, items]) => (
                        <section key={name} className="card py-3!">
                            <h2
                                className={cn(
                                    'flex items-center gap-2 pt-1 pb-2 font-semibold',
                                    name === 'Late' && 'text-(--o-danger)',
                                )}
                            >
                                {t(name)}
                                <span className="text-xs font-normal text-(--o-muted)">
                                    {items.length}
                                </span>
                            </h2>
                            <ul className="divide-y divide-(--o-border)">
                                {items.map((x) => (
                                    <Row
                                        key={x.id}
                                        task={x}
                                        showPerson={view !== 'assigned'}
                                    />
                                ))}
                            </ul>
                        </section>
                    ))}
            </div>
        </>
    );
}

function Row({ task: x, showPerson }: { task: MyTask; showPerson: boolean }) {
    const [steps, setSteps] = useState(false);
    const done = x.status === 'done';
    const waits = done
        ? undefined
        : x.blockers?.find((b) => b.status !== 'done');
    const ticked = x.checklist.filter((c) => c.done).length;

    return (
        <li className="py-3">
            <div className="flex items-start gap-3">
                <span className="pt-0.5">
                    <Tick task={x} disabled={!x.can_tick || !!waits} />
                </span>
                <div className="min-w-0 flex-1">
                    <Link
                        href={`/office/tasks/${x.id}`}
                        className={cn(
                            'font-medium hover:text-(--o-primary)',
                            done && 'text-(--o-muted) line-through',
                        )}
                    >
                        {x.title}
                    </Link>
                    <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--o-muted)">
                        <span>
                            {x.project?.key}-{x.number} · {x.project?.name}
                        </span>
                        {x.due_on && (
                            <span
                                className={cn(
                                    !done &&
                                        x.due_on < isoDate() &&
                                        'font-medium text-(--o-danger)',
                                )}
                            >
                                {t('Due :date', { date: formatDate(x.due_on) })}
                            </span>
                        )}
                        {showPerson && (
                            <span>{x.assignee?.name ?? t('Nobody yet')}</span>
                        )}
                        {['high', 'urgent'].includes(x.priority) && !done && (
                            <Status value={x.priority} />
                        )}
                        {x.checklist.length > 0 && (
                            <button
                                type="button"
                                className="inline-flex items-center gap-1 text-(--o-primary-dark) hover:underline"
                                aria-expanded={steps}
                                onClick={() => setSteps(!steps)}
                            >
                                <Icon name="ListChecks" />
                                {t(':done of :all steps', {
                                    done: ticked,
                                    all: x.checklist.length,
                                })}
                                <Icon name={steps ? 'CaretUp' : 'CaretDown'} />
                            </button>
                        )}
                    </p>
                    {waits && (
                        <p className="mt-1 flex items-center gap-1 text-xs text-(--o-muted)">
                            <Icon name="LockSimple" />
                            {t('Waits for: :task', { task: waits.title })}
                        </p>
                    )}
                    {steps && (
                        <ul className="mt-2">
                            {x.checklist.map((c) => (
                                <li key={c.id}>
                                    <label className="flex items-center gap-3 py-1.5">
                                        <input
                                            type="checkbox"
                                            className="size-4 accent-(--o-primary)"
                                            checked={c.done}
                                            disabled={!x.can_tick}
                                            onChange={() =>
                                                router.post(
                                                    `/office/tasks/${x.id}/checklist/${c.id}/toggle`,
                                                    {},
                                                    {
                                                        preserveScroll: true,
                                                        onError: showErrors,
                                                    },
                                                )
                                            }
                                        />
                                        <span
                                            className={cn(
                                                c.done &&
                                                    'text-(--o-muted) line-through',
                                            )}
                                        >
                                            {c.title}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                {x.can_tick ? (
                    <select
                        className="form-select w-auto! shrink-0 py-1.5! text-xs"
                        aria-label={t('Status of :task', { task: x.title })}
                        value={x.status}
                        onChange={(e) => setTaskStatus(x.id, e.target.value)}
                    >
                        {taskStatuses.map((s) => (
                            <option key={s} value={s}>
                                {label(s)}
                            </option>
                        ))}
                    </select>
                ) : (
                    <Status value={x.status} />
                )}
            </div>
        </li>
    );
}
