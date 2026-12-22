import { Link, router } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { Progress, hours } from '@/components/office/project/parts';
import type { ProjectProps } from '@/components/office/project/types';
import {
    ActionButton,
    Avatar,
    Panel,
    Status,
    showErrors,
} from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Sprint, Task } from '@/types/office';

const fields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, placeholder: 'Sprint 1' },
    { name: 'goal', label: 'Goal', type: 'textarea', rows: 2 },
    {
        name: 'starts_on',
        label: 'Start',
        type: 'date',
        required: true,
        half: true,
    },
    { name: 'ends_on', label: 'End', type: 'date', required: true, half: true },
];

/** Work in short rounds: a backlog, the sprint that runs, and those that come next. */
export function Sprints({
    project,
    tasks,
    sprints,
    canManage,
    canContribute,
}: Pick<
    ProjectProps,
    'project' | 'tasks' | 'sprints' | 'canManage' | 'canContribute'
>) {
    const base = `/office/projects/${project.id}/sprints`;
    const open = sprints.filter((s) => s.status !== 'closed');
    const closed = sprints.filter((s) => s.status === 'closed');
    const backlog = tasks.filter((x) => !x.sprint_id && x.status !== 'done');
    const rows = (items: Task[]) => (
        <Rows
            items={items}
            projectId={project.id}
            projectKey={project.key}
            sprints={open}
            editable={canContribute}
        />
    );

    return (
        <div className="grid gap-5">
            {canManage && (
                <div>
                    <FormDialog
                        trigger={t('Plan a sprint')}
                        icon="Plus"
                        title={t('Plan a sprint')}
                        fields={fields}
                        initial={{
                            name: `Sprint ${sprints.length + 1}`,
                            starts_on: isoDate(),
                            ends_on: isoDate(14),
                        }}
                        action={base}
                    />
                </div>
            )}
            {open.map((s) => {
                const items = tasks.filter((x) => x.sprint_id === s.id);
                const done = items.filter((x) => x.status === 'done').length;

                return (
                    <Panel
                        key={s.id}
                        title={s.name}
                        icon="Target"
                        actions={
                            <span className="flex flex-wrap items-center gap-1.5">
                                <Status value={s.status} />
                                {canManage && (
                                    <>
                                        {s.status === 'planned' ? (
                                            <>
                                                <ActionButton
                                                    href={`${base}/${s.id}/start`}
                                                    icon="Play"
                                                    variant="primary"
                                                >
                                                    {t('Start')}
                                                </ActionButton>
                                                <ActionButton
                                                    href={`${base}/${s.id}`}
                                                    method="delete"
                                                    icon="Trash"
                                                    title={t('Remove')}
                                                    confirm={t(
                                                        'Remove this sprint? Its tasks go back to the backlog.',
                                                    )}
                                                />
                                            </>
                                        ) : (
                                            <FormDialog
                                                trigger={t('Close')}
                                                icon="Check"
                                                small
                                                title={t('Close :name', {
                                                    name: s.name,
                                                })}
                                                subtitle={t(
                                                    ':done of :all tasks are done.',
                                                    { done, all: items.length },
                                                )}
                                                fields={[
                                                    {
                                                        name: 'next_id',
                                                        label: 'Move unfinished tasks to',
                                                        type: 'select',
                                                        none: 'Backlog',
                                                        options: open.filter(
                                                            (o) =>
                                                                o.status ===
                                                                'planned',
                                                        ),
                                                    },
                                                ]}
                                                action={`${base}/${s.id}/close`}
                                                submit="Close the sprint"
                                            />
                                        )}
                                        <FormDialog
                                            icon="PencilSimple"
                                            small
                                            variant="outline"
                                            triggerTitle={t('Edit')}
                                            title={t('Edit sprint')}
                                            fields={fields}
                                            initial={{
                                                name: s.name,
                                                goal: s.goal,
                                                starts_on: s.starts_on,
                                                ends_on: s.ends_on,
                                            }}
                                            action={`${base}/${s.id}`}
                                            method="put"
                                        />
                                    </>
                                )}
                            </span>
                        }
                    >
                        <p className="mb-3 text-(--o-muted)">
                            {formatDate(s.starts_on)} – {formatDate(s.ends_on)}
                            {' · '}
                            {t(':done of :all tasks done', {
                                done,
                                all: items.length,
                            })}
                            {' · '}
                            {hours(
                                items.reduce(
                                    (n, x) => n + x.estimate_minutes,
                                    0,
                                ),
                            )}{' '}
                            {t('estimated')}
                        </p>
                        {s.goal && <p className="mb-3">{s.goal}</p>}
                        <Progress done={done} all={items.length} />
                        {s.status === 'active' && items.length > 0 && (
                            <Burndown sprint={s} tasks={items} />
                        )}
                        <div className="mt-4">{rows(items)}</div>
                    </Panel>
                );
            })}
            <Panel title={t('Backlog')} icon="Stack">
                {rows(backlog)}
            </Panel>
            {closed.length > 0 && (
                <Panel title={t('Closed sprints')} icon="CheckCircle">
                    <ul className="divide-y divide-(--o-border)">
                        {closed.map((s) => (
                            <li
                                key={s.id}
                                className="grid items-center gap-3 py-2.5 sm:grid-cols-[1fr_200px]"
                            >
                                <span>
                                    <span className="font-medium">
                                        {s.name}
                                    </span>
                                    <span className="block text-xs text-(--o-muted)">
                                        {formatDate(s.starts_on)} –{' '}
                                        {formatDate(s.ends_on)} ·{' '}
                                        {t(':done of :all tasks done', {
                                            done: s.done_count,
                                            all: s.total_count,
                                        })}
                                    </span>
                                </span>
                                <Progress
                                    done={s.done_count}
                                    all={s.total_count}
                                />
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </div>
    );
}

function Rows({
    items,
    projectId,
    projectKey,
    sprints,
    editable,
}: {
    items: Task[];
    projectId: number;
    projectKey: string;
    sprints: Sprint[];
    editable: boolean;
}) {
    if (items.length === 0) {
        return <p className="text-(--o-muted)">{t('No tasks here.')}</p>;
    }

    return (
        <ul className="divide-y divide-(--o-border)">
            {items.map((x) => (
                <li
                    key={x.id}
                    className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2"
                >
                    <Link
                        href={`/office/tasks/${x.id}`}
                        className="min-w-40 flex-1 font-medium hover:text-(--o-primary)"
                    >
                        <span className="mr-2 text-xs font-normal text-(--o-muted)">
                            {projectKey}-{x.number}
                        </span>
                        {x.title}
                    </Link>
                    {x.estimate_minutes > 0 && (
                        <span className="text-xs text-(--o-muted)">
                            {hours(x.estimate_minutes)}
                        </span>
                    )}
                    <Status value={x.status} />
                    {x.assignee && <Avatar name={x.assignee.name} size={24} />}
                    {editable && sprints.length > 0 && (
                        <select
                            className="form-select w-32! py-1! text-xs"
                            aria-label={t('Sprint of :task', { task: x.title })}
                            value={x.sprint_id ?? ''}
                            onChange={(e) =>
                                router.post(
                                    `/office/projects/${projectId}/tasks/bulk`,
                                    {
                                        ids: [x.id],
                                        field: 'sprint_id',
                                        value: e.target.value || null,
                                    },
                                    {
                                        preserveScroll: true,
                                        onError: showErrors,
                                    },
                                )
                            }
                        >
                            <option value="">{t('Backlog')}</option>
                            {sprints.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </select>
                    )}
                </li>
            ))}
        </ul>
    );
}

/** Open tasks at the end of each day, against a steady pace. */
function Burndown({ sprint, tasks }: { sprint: Sprint; tasks: Task[] }) {
    const days: string[] = [];

    for (
        let d = Date.parse(`${sprint.starts_on}T00:00:00Z`);
        d <= Date.parse(`${sprint.ends_on}T00:00:00Z`);
        d += 86400000
    ) {
        days.push(new Date(d).toISOString().slice(0, 10));
    }

    const open = days
        .filter((d) => d <= isoDate())
        .map(
            (d) =>
                tasks.filter(
                    (x) =>
                        !x.completed_at ||
                        isoLocal(x.completed_at) > d,
                ).length,
        );
    const x = (i: number) => 28 + (i / Math.max(1, days.length - 1)) * 560;
    const y = (n: number) => 12 + (1 - n / tasks.length) * 100;

    return (
        <figure className="mt-5">
            <figcaption className="mb-1 flex flex-wrap gap-4 text-xs text-(--o-muted)">
                <strong className="text-(--o-text)">
                    {t('Tasks still open')}
                </strong>
                <span className="inline-flex items-center gap-1.5">
                    <i className="h-0.5 w-4 bg-(--o-primary)" /> {t('Open')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i className="w-4 border-t-2 border-dashed border-slate-400" />{' '}
                    {t('Steady pace')}
                </span>
            </figcaption>
            <svg
                viewBox="0 0 600 136"
                className="w-full max-w-2xl"
                role="img"
                aria-label={`${t('Tasks still open')}: ${open.map((n, i) => `${formatDate(days[i])} ${n}`).join(', ')}`}
            >
                {[0, tasks.length].map((n) => (
                    <g key={n}>
                        <line
                            x1="28"
                            x2="588"
                            y1={y(n)}
                            y2={y(n)}
                            stroke="#e2eaf4"
                        />
                        <text
                            x="20"
                            y={y(n) + 4}
                            textAnchor="end"
                            fontSize="11"
                            fill="#5b6b86"
                        >
                            {n}
                        </text>
                    </g>
                ))}
                <line
                    x1={x(0)}
                    y1={y(tasks.length)}
                    x2={x(days.length - 1)}
                    y2={y(0)}
                    stroke="#94a3b8"
                    strokeWidth="1.5"
                    strokeDasharray="5 5"
                />
                <polyline
                    points={open.map((n, i) => `${x(i)},${y(n)}`).join(' ')}
                    fill="none"
                    stroke="var(--o-primary)"
                    strokeWidth="2"
                />
                {open.map((n, i) => (
                    <g key={days[i]}>
                        <circle
                            cx={x(i)}
                            cy={y(n)}
                            r="4"
                            fill="var(--o-primary)"
                            stroke="#fff"
                            strokeWidth="2"
                        />
                        <circle cx={x(i)} cy={y(n)} r="12" fill="transparent">
                            <title>{`${formatDate(days[i])}: ${n}`}</title>
                        </circle>
                    </g>
                ))}
                <text x="28" y="130" fontSize="11" fill="#5b6b86">
                    {formatDate(sprint.starts_on).slice(0, -5)}
                </text>
                <text
                    x="588"
                    y="130"
                    textAnchor="end"
                    fontSize="11"
                    fill="#5b6b86"
                >
                    {formatDate(sprint.ends_on).slice(0, -5)}
                </text>
            </svg>
        </figure>
    );
}

/** The local calendar day of a moment. */
function isoLocal(moment: string) {
    const d = new Date(moment);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
