import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { showErrors } from '@/components/office/ui';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export const setTaskStatus = (
    id: number,
    status: string,
    onFinish?: () => void,
) =>
    router.put(
        `/office/tasks/${id}/status`,
        { status },
        {
            preserveScroll: true,
            preserveState: true,
            onError: showErrors,
            onFinish,
        },
    );

/** The round box that finishes a task, or takes the tick back. */
export function Tick({
    task,
    disabled,
    size = 22,
}: {
    task: { id: number; title: string; status: string };
    disabled?: boolean;
    size?: number;
}) {
    const [saving, setSaving] = useState(false);
    const done = task.status === 'done';
    // The tick shows straight away. It goes back when the server says no.
    const shown = saving ? !done : done;
    const name = t(
        done ? 'Not finished after all: :task' : 'Mark as finished: :task',
        { task: task.title },
    );

    return (
        <button
            type="button"
            role="checkbox"
            aria-checked={shown}
            aria-label={name}
            title={disabled ? undefined : name}
            disabled={disabled || saving}
            style={{ width: size, height: size }}
            className={cn(
                'relative inline-grid shrink-0 place-items-center rounded-full border-2 transition-colors after:absolute after:-inset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--o-primary)',
                shown
                    ? 'border-emerald-600 bg-emerald-600 text-white'
                    : 'border-[#9fb0c8] bg-white text-transparent',
                !shown &&
                    !disabled &&
                    'hover:border-emerald-600 hover:text-emerald-600',
                disabled && 'opacity-50',
            )}
            // On the board the card itself listens to the pointer and the keyboard.
            onPointerDown={(e) => e.stopPropagation()}
            onTouchStart={(e) => e.stopPropagation()}
            onKeyDown={(e) => e.stopPropagation()}
            onClick={() => {
                setSaving(true);
                setTaskStatus(task.id, done ? 'in_progress' : 'done', () =>
                    setSaving(false),
                );
            }}
        >
            <Icon name="Check" size={size * 0.6} />
        </button>
    );
}
