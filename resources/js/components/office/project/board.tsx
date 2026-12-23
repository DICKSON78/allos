import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    TouchSensor,
    closestCorners,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { taskStatuses } from '@/components/office/project/fields';
import { LabelChips } from '@/components/office/project/parts';
import { Tick } from '@/components/office/project/tick';
import { Avatar, Status, showErrors } from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Task } from '@/types/office';

export function Board({
    tasks: saved,
    projectKey,
    editable,
}: {
    tasks: Task[];
    projectKey: string;
    editable: boolean;
}) {
    // While a move is being saved, show it straight away.
    const [draft, setDraft] = useState<Task[] | null>(null);
    const [dragging, setDragging] = useState<Task | null>(null);
    const tasks = draft ?? saved;
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 200, tolerance: 6 },
        }),
        useSensor(KeyboardSensor),
    );

    const drop = ({ active, over }: DragEndEvent) => {
        setDragging(null);
        const task = tasks.find((x) => x.id === active.id);

        if (!task || !over || over.id === active.id) {
            return;
        }

        const target = tasks.find((x) => x.id === over.id);
        const status = target?.status ?? String(over.id);
        const column = tasks.filter(
            (x) => x.status === status && x.id !== task.id,
        );
        const at = target
            ? column.findIndex((x) => x.id === target.id)
            : column.length;
        column.splice(at, 0, { ...task, status });
        setDraft([
            ...tasks.filter((x) => x.status !== status && x.id !== task.id),
            ...column,
        ]);
        router.post(
            `/office/tasks/${task.id}/move`,
            { status, order: column.map((x) => x.id) },
            {
                preserveScroll: true,
                preserveState: true,
                onError: showErrors,
                onFinish: () => setDraft(null),
            },
        );
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCorners}
            onDragStart={({ active }) =>
                setDragging(tasks.find((x) => x.id === active.id) ?? null)
            }
            onDragCancel={() => setDragging(null)}
            onDragEnd={drop}
        >
            <div className="-mx-1 flex gap-4 overflow-x-auto px-1 pb-4">
                {taskStatuses.map((status) => {
                    const items = tasks.filter((x) => x.status === status);

                    return (
                        <Column key={status} id={status} count={items.length}>
                            {items.map((task) => (
                                <DraggableCard
                                    key={task.id}
                                    task={task}
                                    projectKey={projectKey}
                                    disabled={!editable}
                                />
                            ))}
                        </Column>
                    );
                })}
            </div>
            <DragOverlay>
                {dragging && (
                    <Card task={dragging} projectKey={projectKey} lifted />
                )}
            </DragOverlay>
        </DndContext>
    );
}

function Column({
    id,
    count,
    children,
}: {
    id: string;
    count: number;
    children: ReactNode;
}) {
    const { setNodeRef, isOver } = useDroppable({ id });

    return (
        <section
            ref={setNodeRef}
            aria-label={label(id)}
            className={cn(
                'min-h-64 w-72 shrink-0 rounded-2xl border border-transparent bg-[#e9eff7] p-3 lg:w-auto lg:min-w-60 lg:flex-1',
                isOver && 'border-(--o-primary)',
            )}
        >
            <h2 className="mb-3 flex items-center justify-between px-1 text-[13px] font-semibold">
                {label(id)}
                <span className="rounded-full bg-white px-2 py-0.5 text-xs text-(--o-muted)">
                    {count}
                </span>
            </h2>
            <div className="space-y-2.5">{children}</div>
        </section>
    );
}

function DraggableCard({
    task,
    projectKey,
    disabled,
}: {
    task: Task;
    projectKey: string;
    disabled: boolean;
}) {
    const drag = useDraggable({ id: task.id, disabled });
    const drop = useDroppable({ id: task.id });

    return (
        <div
            ref={(node) => {
                drag.setNodeRef(node);
                drop.setNodeRef(node);
            }}
            {...drag.listeners}
            {...drag.attributes}
            role="group"
            aria-label={task.title}
            className={cn(
                'rounded-xl focus-visible:outline-2 focus-visible:outline-(--o-primary)',
                drag.isDragging && 'opacity-30',
                drop.isOver && !drag.isDragging && 'pt-3',
            )}
        >
            <Card task={task} projectKey={projectKey} editable={!disabled} />
        </div>
    );
}

function Card({
    task,
    projectKey,
    lifted,
    editable = true,
}: {
    task: Task;
    projectKey: string;
    editable?: boolean;
    lifted?: boolean;
}) {
    const waits = task.blockers?.some((b) => b.status !== 'done');
    const late =
        task.due_on && task.status !== 'done' && task.due_on < isoDate();

    return (
        <article
            className={cn(
                'rounded-xl border border-(--o-border) bg-white p-3.5',
                lifted && 'rotate-2 shadow-xl',
            )}
        >
            <div className="flex items-start gap-2.5">
                <div className="min-w-0 flex-1">
                    <p className="mb-1 truncate text-xs text-(--o-muted)">
                        {projectKey}-{task.number}
                        {task.parent && ` · ${task.parent.title}`}
                    </p>
                    <Link
                        href={`/office/tasks/${task.id}`}
                        draggable={false}
                        className="font-medium hover:text-(--o-primary)"
                    >
                        {task.title}
                    </Link>
                </div>
                <Tick task={task} disabled={!editable} />
            </div>
            <LabelChips labels={task.labels} className="mt-2" />
            <div className="mt-3 flex flex-wrap items-center gap-2.5 text-xs text-(--o-muted)">
                {task.kind !== 'task' && <Status value={task.kind} />}
                {waits && task.status !== 'done' && (
                    <Icon
                        name="LockSimple"
                        label={t('Waits for another task')}
                    />
                )}
                {task.priority !== 'medium' && <Status value={task.priority} />}
                {task.due_on && (
                    <span className={late ? 'text-(--o-danger)' : undefined}>
                        {formatDate(task.due_on).slice(0, -5)}
                    </span>
                )}
                {!!task.checklist_count && (
                    <span className="inline-flex items-center gap-1">
                        <Icon name="ListChecks" />
                        {task.checklist_done_count}/{task.checklist_count}
                    </span>
                )}
                {!!task.comments_count && (
                    <span className="inline-flex items-center gap-1">
                        <Icon name="ChatCircleText" /> {task.comments_count}
                    </span>
                )}
                {task.assignee && (
                    <span className="ml-auto">
                        <Avatar name={task.assignee.name} size={26} />
                    </span>
                )}
            </div>
        </article>
    );
}
