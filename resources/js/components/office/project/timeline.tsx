import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { PointerEvent } from 'react';
import { taskBase } from '@/components/office/project/fields';
import type { Milestone } from '@/components/office/project/types';
import { Empty, showErrors } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Task } from '@/types/office';

const DAY = 86400000;
const ROW = 38;
const zooms: [string, number][] = [
    ['Days', 32],
    ['Weeks', 14],
    ['Months', 5],
];
const colors: Record<string, string> = {
    todo: '#b4c3d9',
    in_progress: '#109fe3',
    review: '#8fd0f2',
    done: '#2c3892',
};
const day = (iso: string) =>
    Math.round(Date.parse(`${iso.slice(0, 10)}T00:00:00Z`) / DAY);
const iso = (n: number) => new Date(n * DAY).toISOString().slice(0, 10);

type Bar = { task: Task; from: number; to: number; row: number };

/** A Gantt chart. Bars can be dragged to move a task in time. */
export function Timeline({
    tasks,
    milestones,
    editable,
}: {
    tasks: Task[];
    milestones: Milestone[];
    editable: boolean;
}) {
    const [width, setWidth] = useState(14);
    const [drag, setDrag] = useState<{
        id: number;
        x: number;
        by: number;
    } | null>(null);
    const dated = tasks.filter((x) => x.due_on || x.starts_on);
    const points = [
        day(isoDate()),
        ...dated.flatMap((x) => [
            day((x.starts_on ?? x.due_on)!),
            day((x.due_on ?? x.starts_on)!),
        ]),
        ...milestones.filter((m) => m.due_on).map((m) => day(m.due_on!)),
    ];

    if (dated.length === 0) {
        return (
            <div className="card">
                <Empty
                    icon="ChartBar"
                    message={t('Give tasks a start and a due date to see them here.')}
                />
            </div>
        );
    }

    const first = Math.min(...points) - 3;
    const days = Math.max(...points) - first + 8;
    const groups = [...milestones, null]
        .map((m) => ({
            milestone: m,
            tasks: dated
                .filter((x) => x.milestone_id === (m?.id ?? null))
                .sort((a, b) =>
                    (a.starts_on ?? a.due_on)!.localeCompare(
                        (b.starts_on ?? b.due_on)!,
                    ),
                ),
        }))
        .filter((g) => g.tasks.length > 0 || g.milestone?.due_on);
    let row = 0;
    const bars: Bar[] = [];
    const heads = groups.map((g) => {
        const at = row++;
        g.tasks.forEach((task) => {
            const by = drag?.id === task.id ? drag.by : 0;
            bars.push({
                task,
                from: day((task.starts_on ?? task.due_on)!) - first + by,
                to: day((task.due_on ?? task.starts_on)!) - first + by + 1,
                row: row++,
            });
        });

        return { ...g, row: at };
    });
    const months = Array.from({ length: days }, (_, i) => iso(first + i))
        .map((d, i) => ({ d, i }))
        .filter(({ d, i }) => i === 0 || d.endsWith('-01'));
    const step = width > 20 ? 1 : 7;
    const byId = new Map(bars.map((b) => [b.task.id, b]));
    const drop = (e: PointerEvent, task: Task) => {
        if (!drag) {
            return;
        }

        // The last move may not have been drawn yet, so measure again.
        const by = Math.round((e.clientX - drag.x) / width);
        e.currentTarget.releasePointerCapture(e.pointerId);

        if (by === 0) {
            setDrag(null);

            return;
        }

        setDrag({ ...drag, by });
        const move = (d: string | null) => d && iso(day(d) + by);
        router.put(
            `/office/tasks/${task.id}`,
            {
                ...taskBase(task),
                starts_on: move(task.starts_on),
                due_on: move(task.due_on),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onError: showErrors,
                onFinish: () => setDrag(null),
            },
        );
    };

    return (
        <>
            <div className="mb-3 flex flex-wrap items-center gap-4 text-xs text-(--o-muted)">
                {Object.entries(colors).map(([s, c]) => (
                    <span key={s} className="inline-flex items-center gap-1.5">
                        <i
                            className="size-2.5 rounded-sm"
                            style={{ background: c }}
                        />
                        {label(s)}
                    </span>
                ))}
                <span className="ml-auto flex gap-1">
                    {zooms.map(([name, w]) => (
                        <button
                            key={name}
                            type="button"
                            className="tab"
                            aria-pressed={w === width}
                            onClick={() => setWidth(w)}
                        >
                            {t(name)}
                        </button>
                    ))}
                </span>
            </div>
            <div className="overflow-x-auto rounded-(--o-radius-card) border border-(--o-border) bg-white">
                <div className="flex w-max min-w-full">
                    <div className="sticky left-0 z-20 w-40 shrink-0 border-r border-(--o-border) bg-white sm:w-64">
                        <div className="h-12 border-b border-(--o-border)" />
                        {heads.map((g) => (
                            <div key={g.milestone?.id ?? 0}>
                                <p
                                    className="flex items-center truncate bg-(--o-tint) px-3 text-xs font-semibold"
                                    style={{ height: ROW }}
                                >
                                    {g.milestone?.name ?? t('No milestone')}
                                </p>
                                {g.tasks.map((x) => (
                                    <Link
                                        key={x.id}
                                        href={`/office/tasks/${x.id}`}
                                        className="flex items-center px-3 text-[13px] hover:text-(--o-primary)"
                                        style={{ height: ROW }}
                                        title={x.title}
                                    >
                                        <span className="truncate">
                                            {x.title}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        ))}
                    </div>
                    <div
                        className="relative"
                        style={{
                            width: days * width,
                            height: 48 + row * ROW,
                        }}
                    >
                        <div className="relative h-12 border-b border-(--o-border) text-[11px] text-(--o-muted)">
                            {months.map(({ d, i }) => (
                                <span
                                    key={d}
                                    className="absolute top-1.5 font-semibold whitespace-nowrap text-(--o-text)"
                                    style={{ left: i * width + 4 }}
                                >
                                    {(i > 0 || !months[1] || months[1].i * width > 70) &&
                                        formatDate(d).slice(-8)}
                                </span>
                            ))}
                            {width > 5 &&
                                Array.from({ length: days }, (_, i) => i)
                                    .filter((i) => (first + i + 3) % step === 0)
                                    .map((i) => (
                                        <span
                                            key={i}
                                            className="absolute bottom-1"
                                            style={{ left: i * width + 4 }}
                                        >
                                            {Number(iso(first + i).slice(-2))}
                                        </span>
                                    ))}
                        </div>
                        <div
                            className="absolute top-12 bottom-0 w-0.5 bg-(--o-danger)/50"
                            style={{
                                left: (day(isoDate()) - first + 0.5) * width,
                            }}
                            title={t('Today')}
                        />
                        {heads.map((g) => (
                            <div
                                key={g.milestone?.id ?? 0}
                                className="absolute inset-x-0 -z-0 bg-(--o-tint)/60"
                                style={{ top: 48 + g.row * ROW, height: ROW }}
                            >
                                {g.milestone?.due_on && (
                                    <span
                                        className="absolute top-1/2 size-3 -translate-1/2 rotate-45 rounded-[2px] bg-(--o-primary-dark)"
                                        style={{
                                            left:
                                                (day(g.milestone.due_on) -
                                                    first +
                                                    0.5) *
                                                width,
                                        }}
                                        title={`${g.milestone.name}: ${formatDate(g.milestone.due_on)}`}
                                    />
                                )}
                            </div>
                        ))}
                        <svg
                            className="pointer-events-none absolute top-12 left-0"
                            width={days * width}
                            height={row * ROW}
                            aria-hidden="true"
                        >
                            {bars.flatMap((b) =>
                                (b.task.blockers ?? []).map((k) => {
                                    const from = byId.get(k.id);

                                    if (!from) {
                                        return null;
                                    }

                                    const x1 = from.to * width;
                                    const x2 = b.from * width;
                                    const y1 = (from.row + 0.5) * ROW;
                                    const y2 = (b.row + 0.5) * ROW;
                                    const mid = Math.max(x1 + 6, x2 - 8);
                                    const lane =
                                        x2 - 8 < x1 + 6
                                            ? `V${y2 - Math.sign(y2 - y1) * (ROW / 2)}H${x2 - 8}`
                                            : '';

                                    return (
                                        <path
                                            key={`${k.id}-${b.task.id}`}
                                            d={`M${x1} ${y1}H${mid}${lane}V${y2}H${x2 - 1}m-4 -3l4 3l-4 3`}
                                            fill="none"
                                            stroke="#7c8db0"
                                            strokeWidth="1.5"
                                        />
                                    );
                                }),
                            )}
                        </svg>
                        {bars.map((b) => {
                            const late =
                                b.task.status !== 'done' &&
                                b.task.due_on &&
                                b.task.due_on < isoDate();

                            return (
                                <div
                                    key={b.task.id}
                                    title={`${b.task.title}\n${formatDate(b.task.starts_on)} – ${formatDate(b.task.due_on)}\n${b.task.assignee?.name ?? t('Nobody yet')}`}
                                    className="absolute rounded-md"
                                    style={{
                                        left: b.from * width + 1,
                                        width: Math.max(
                                            6,
                                            (b.to - b.from) * width - 2,
                                        ),
                                        top: 48 + b.row * ROW + 10,
                                        height: ROW - 20,
                                        background: colors[b.task.status],
                                        outline: late
                                            ? '2px solid var(--o-danger)'
                                            : undefined,
                                        cursor: editable ? 'grab' : undefined,
                                        touchAction: 'pan-y',
                                    }}
                                    onPointerDown={(e) => {
                                        if (editable && e.button === 0) {
                                            e.currentTarget.setPointerCapture(
                                                e.pointerId,
                                            );
                                            setDrag({
                                                id: b.task.id,
                                                x: e.clientX,
                                                by: 0,
                                            });
                                        }
                                    }}
                                    onPointerMove={(e) =>
                                        drag?.id === b.task.id &&
                                        setDrag({
                                            ...drag,
                                            by: Math.round(
                                                (e.clientX - drag.x) / width,
                                            ),
                                        })
                                    }
                                    onPointerUp={(e) => drop(e, b.task)}
                                    onPointerCancel={() => setDrag(null)}
                                />
                            );
                        })}
                    </div>
                </div>
            </div>
            {tasks.length > dated.length && (
                <p className="mt-3 text-xs text-(--o-muted)">
                    {t('Tasks without a date: :n', {
                        n: tasks.length - dated.length,
                    })}
                </p>
            )}
        </>
    );
}
