import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { choices, priorities, taskStatuses } from '@/components/office/project/fields';
import { LabelChips, hours } from '@/components/office/project/parts';
import { Tick } from '@/components/office/project/tick';
import type { ProjectProps } from '@/components/office/project/types';
import { DataTable, Modal, Status, showErrors } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Task } from '@/types/office';

/** Tasks as rows, with one change for many at once. */
export function TaskList({
    project,
    tasks,
    milestones,
    sprints,
    canManage,
    canContribute,
}: Pick<
    ProjectProps,
    | 'project'
    | 'tasks'
    | 'milestones'
    | 'sprints'
    | 'canManage'
    | 'canContribute'
>) {
    const [picked, setPicked] = useState<number[]>([]);
    const [deleting, setDeleting] = useState(false);
    const chosen = picked.filter((id) => tasks.some((x) => x.id === id));
    const change = (field: string, value: string | null) =>
        router.post(
            `/office/projects/${project.id}/tasks/bulk`,
            { ids: chosen, field, value },
            {
                preserveScroll: true,
                onSuccess: () => setPicked([]),
                onError: showErrors,
                onFinish: () => setDeleting(false),
            },
        );
    const actions: [string, string, Option[], string?][] = [
        ['Status', 'status', choices(taskStatuses)],
        ['Priority', 'priority', choices(priorities)],
        [
            'Assignee',
            'assignee_id',
            project.members.filter((m) => m.pivot.role !== 'viewer'),
            'Nobody',
        ],
        [
            'Sprint',
            'sprint_id',
            sprints.filter((s) => s.status !== 'closed'),
            'Backlog',
        ],
        ['Milestone', 'milestone_id', milestones, 'No milestone'],
    ];

    return (
        <>
            {chosen.length > 0 && (
                <div className="sticky top-2 z-10 mb-3 flex flex-wrap items-center gap-2 rounded-2xl border border-(--o-border) bg-white px-4 py-2.5">
                    <strong className="mr-2">
                        {t(':n selected', { n: chosen.length })}
                    </strong>
                    {actions.map(([name, field, options, none]) => (
                        <select
                            key={field}
                            className="form-select w-auto! py-1.5! text-xs"
                            aria-label={t(name)}
                            value=""
                            onChange={(e) =>
                                change(
                                    field,
                                    e.target.value === 'none'
                                        ? null
                                        : e.target.value,
                                )
                            }
                        >
                            <option value="">{t(name)}…</option>
                            {none && <option value="none">{t(none)}</option>}
                            {options.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                    ))}
                    {canManage && (
                        <button
                            type="button"
                            className="btn-outline btn-xs"
                            onClick={() => setDeleting(true)}
                        >
                            {t('Delete')}
                        </button>
                    )}
                    <button
                        type="button"
                        className="ml-auto text-xs text-(--o-muted) hover:underline"
                        onClick={() => setPicked([])}
                    >
                        {t('Clear')}
                    </button>
                </div>
            )}
            <Modal
                open={deleting}
                onClose={() => setDeleting(false)}
                title={t('Please confirm')}
                subtitle={t(
                    'Delete :n tasks with their comments, files and logged time?',
                    { n: chosen.length },
                )}
            >
                <div className="modal-footer mt-0!">
                    <button
                        type="button"
                        className="btn-danger"
                        onClick={() => change('delete', null)}
                    >
                        {t('Yes, delete')}
                    </button>
                </div>
            </Modal>
            <DataTable
                rows={tasks}
                icon="ListChecks"
                empty={t('No tasks here.')}
                columns={[
                    ...(canContribute
                        ? [
                              {
                                  label: 'Select',
                                  className: 'w-10',
                                  cell: (x: Task) => (
                                      <input
                                          type="checkbox"
                                          className="size-4 accent-(--o-primary)"
                                          aria-label={t('Select :task', {
                                              task: x.title,
                                          })}
                                          checked={picked.includes(x.id)}
                                          onChange={(e) =>
                                              setPicked(
                                                  e.target.checked
                                                      ? [...picked, x.id]
                                                      : picked.filter(
                                                            (id) => id !== x.id,
                                                        ),
                                              )
                                          }
                                      />
                                  ),
                              },
                          ]
                        : []),
                    {
                        label: 'Done',
                        className: 'w-12',
                        cell: (x) => <Tick task={x} disabled={!canContribute} />,
                    },
                    {
                        label: 'Task',
                        cell: (x) => (
                            <>
                                <Link
                                    href={`/office/tasks/${x.id}`}
                                    className="font-medium hover:text-(--o-primary)"
                                >
                                    {x.title}
                                </Link>
                                <p className="text-xs text-(--o-muted)">
                                    {project.key}-{x.number}
                                    {x.parent && ` · ${x.parent.title}`}
                                </p>
                                <LabelChips
                                    labels={x.labels}
                                    className="mt-1"
                                />
                            </>
                        ),
                    },
                    { label: 'Assignee', cell: (x) => x.assignee?.name ?? '–' },
                    {
                        label: 'Priority',
                        cell: (x) => <Status value={x.priority} />,
                    },
                    {
                        label: 'Due',
                        cell: (x) => (
                            <span
                                className={
                                    x.due_on &&
                                    x.status !== 'done' &&
                                    x.due_on < isoDate()
                                        ? 'font-medium text-(--o-danger)'
                                        : undefined
                                }
                            >
                                {formatDate(x.due_on)}
                            </span>
                        ),
                    },
                    {
                        label: 'Time',
                        cell: (x) =>
                            x.estimate_minutes
                                ? `${hours(x.logged_minutes)} / ${hours(x.estimate_minutes)}`
                                : Number(x.logged_minutes)
                                  ? hours(x.logged_minutes)
                                  : '–',
                    },
                    { label: 'Status', cell: (x) => <Status value={x.status} /> },
                ]}
            />
        </>
    );
}
