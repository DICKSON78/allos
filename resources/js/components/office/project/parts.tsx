import { SubNav } from '@/components/office/sub-nav';
import type { SubPage } from '@/components/office/sub-nav';
import { cn } from '@/lib/utils';
import type { Label } from '@/types/office';

const pages: SubPage[] = [
    { path: '/office/projects', label: 'Projects', icon: 'Kanban' },
    { path: '/office/my-tasks', label: 'My tasks', icon: 'ListChecks' },
    { path: '/office/project-time', label: 'Time', icon: 'Timer' },
    {
        path: '/office/workload',
        label: 'Workload',
        icon: 'UsersThree',
        can: 'projects.view-all',
    },
];

export const ProjectNav = () => <SubNav name="Projects" pages={pages} />;

const colors: Record<string, string> = {
    blue: 'bg-(--o-primary-light) text-(--o-primary-dark)',
    green: 'bg-emerald-100 text-emerald-800',
    amber: 'bg-amber-100 text-amber-800',
    red: 'bg-red-100 text-red-800',
    gray: 'bg-slate-200 text-slate-700',
};

export function LabelChips({
    labels,
    className,
}: {
    labels?: Label[];
    className?: string;
}) {
    return labels?.length ? (
        <span className={cn('flex flex-wrap gap-1', className)}>
            {labels.map((l) => (
                <span
                    key={l.id}
                    className={cn(
                        'rounded-md px-1.5 py-0.5 text-[11px] font-medium',
                        colors[l.color] ?? colors.gray,
                    )}
                >
                    {l.name}
                </span>
            ))}
        </span>
    ) : null;
}

export function Progress({ done, all }: { done: number; all: number }) {
    return (
        <div className="h-1.5 rounded-full bg-(--o-tint)">
            <div
                className="h-full rounded-full bg-(--o-primary)"
                style={{ width: `${all ? Math.min(100, (done / all) * 100) : 0}%` }}
            />
        </div>
    );
}

/** 90 → "1.5 h" */
export const hours = (minutes: number | string | null | undefined) =>
    `${+(Number(minutes ?? 0) / 60).toFixed(1)} h`;
