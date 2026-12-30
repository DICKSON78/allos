import { DndContext, DragOverlay, KeyboardSensor, PointerSensor, TouchSensor, closestCorners, useDraggable, useDroppable, useSensor, useSensors } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type BoardColumn = { id: string; name: string; note?: string };

type Props<T> = {
    columns: BoardColumn[];
    items: T[];
    columnOf: (item: T) => string;
    title: (item: T) => string;
    /** What stands behind the name of a column, such as the money in it. */
    sum?: (items: T[]) => string;
    fixed?: (item: T) => boolean;
    card: (item: T) => ReactNode;
    /** Saves the move and calls `settle` when it is done. False when something has to be asked first. */
    onMove: (item: T, to: string, settle: () => void) => boolean;
};

/** Cards in columns, moved with the mouse, a finger or the keyboard. */
export function Board<T extends { id: number }>({ columns, items, columnOf, title, sum, fixed, card, onMove }: Props<T>) {
    // While a move is being saved, show it straight away.
    const [moved, setMoved] = useState<{ id: number; to: string } | null>(null);
    const [dragging, setDragging] = useState<T | null>(null);
    const at = (item: T) => (moved?.id === item.id ? moved.to : columnOf(item));
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 6 } }),
        useSensor(KeyboardSensor),
    );
    const drop = ({ active, over }: DragEndEvent) => {
        setDragging(null);
        const item = items.find((i) => i.id === active.id);
        const to = over && String(over.id);

        if (item && to && to !== columnOf(item) && onMove(item, to, () => setMoved(null))) {
            setMoved({ id: item.id, to });
        }
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCorners}
            onDragStart={({ active }) => setDragging(items.find((i) => i.id === active.id) ?? null)}
            onDragCancel={() => setDragging(null)}
            onDragEnd={drop}
        >
            <div className="-mx-1 flex gap-4 overflow-x-auto px-1 pb-4">
                {columns.map((c) => {
                    const here = items.filter((i) => at(i) === c.id);

                    return (
                        <Column key={c.id} column={c} count={here.length} sum={sum?.(here)}>
                            {here.map((i) => (
                                <Draggable key={i.id} id={i.id} title={title(i)} fixed={fixed?.(i)}>
                                    {card(i)}
                                </Draggable>
                            ))}
                        </Column>
                    );
                })}
            </div>
            <DragOverlay>{dragging && <div className="rotate-2 shadow-xl">{card(dragging)}</div>}</DragOverlay>
        </DndContext>
    );
}

function Column({ column, count, sum, children }: { column: BoardColumn; count: number; sum?: string; children: ReactNode }) {
    const { setNodeRef, isOver } = useDroppable({ id: column.id });

    return (
        <section ref={setNodeRef} aria-label={column.name} className={cn('min-h-64 w-72 shrink-0 rounded-2xl border border-transparent bg-[#e9eff7] p-3', isOver && 'border-(--o-primary)')}>
            <h2 className="mb-3 flex items-start justify-between gap-2 px-1 text-[13px] font-semibold">
                <span className="min-w-0 break-words">
                    {column.name}
                    {column.note && <span className="ml-1.5 font-normal text-(--o-muted)">{column.note}</span>}
                    {sum && <span className="block text-xs font-normal text-(--o-muted) tabular-nums">{sum}</span>}
                </span>
                <span className="rounded-full bg-white px-2 py-0.5 text-xs text-(--o-muted)">{count}</span>
            </h2>
            <div className="space-y-2.5">{children}</div>
        </section>
    );
}

function Draggable({ id, title, fixed, children }: { id: number; title: string; fixed?: boolean; children: ReactNode }) {
    const drag = useDraggable({ id, disabled: fixed });

    return (
        <div
            ref={drag.setNodeRef}
            {...drag.listeners}
            {...drag.attributes}
            role="group"
            aria-label={title}
            className={cn('rounded-xl focus-visible:outline-2 focus-visible:outline-(--o-primary)', drag.isDragging && 'opacity-30')}
        >
            {children}
        </div>
    );
}
