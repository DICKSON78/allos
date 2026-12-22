import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type DonutPart = {
    name: string;
    value: number;
    color: string;
    /** How the figure is written, when it is not a plain number. */
    text?: string;
};

/** A ring split into parts. Without a label it is treated as decoration. */
export function Donut({
    parts,
    thickness = 15,
    label,
    className,
    children,
}: {
    parts: DonutPart[];
    thickness?: number;
    label?: string;
    className?: string;
    children?: ReactNode;
}) {
    const shown = parts.filter((p) => p.value > 0);
    const total = shown.reduce((sum, p) => sum + p.value, 0);
    const radius = 50 - thickness / 2;
    // The space between parts is 2 units wide on the ring; one part needs none.
    const gap = shown.length > 1 ? 200 / (2 * Math.PI * radius) : 0;

    return (
        <div className={cn('relative aspect-square', className)}>
            <svg
                viewBox="0 0 100 100"
                fill="none"
                className="size-full -rotate-90"
                role={label ? 'img' : undefined}
                aria-label={
                    label &&
                    `${label}: ${shown.map((p) => `${p.name} ${p.text ?? p.value}`).join(', ')}`
                }
                aria-hidden={label ? undefined : true}
            >
                {total === 0 && (
                    <circle
                        cx="50"
                        cy="50"
                        r={radius}
                        stroke="#e2eaf4"
                        strokeWidth={thickness}
                    />
                )}
                {shown.map((p, i) => {
                    const share = (p.value / total) * 100;
                    const start =
                        (shown.slice(0, i).reduce((s, x) => s + x.value, 0) /
                            total) *
                        100;

                    return (
                        <circle
                            key={p.name}
                            cx="50"
                            cy="50"
                            r={radius}
                            pathLength={100}
                            stroke={p.color}
                            strokeWidth={thickness}
                            strokeDasharray={`${Math.max(share - gap, 0.8)} 100`}
                            strokeDashoffset={-(start + gap / 2)}
                            className={label && 'hover:opacity-75'}
                        >
                            {label && (
                                <title>{`${p.name}: ${p.text ?? p.value} (${Math.round(share)}%)`}</title>
                            )}
                        </circle>
                    );
                })}
            </svg>
            {children && (
                <div className="pointer-events-none absolute inset-0 grid place-content-center text-center">
                    {children}
                </div>
            )}
        </div>
    );
}

/** The ring with its total in the middle and every figure listed beside it. */
export function DonutChart({
    parts,
    label,
    total,
    unit,
}: {
    parts: DonutPart[];
    label: string;
    total: ReactNode;
    unit: string;
}) {
    return (
        <div className="flex flex-wrap items-center justify-center gap-x-8 gap-y-5">
            <Donut parts={parts} label={label} className="w-40 shrink-0">
                <span className="text-2xl leading-tight font-bold">
                    {total}
                </span>
                <span className="text-xs text-(--o-muted)">{unit}</span>
            </Donut>
            <ul className="min-w-48 flex-1 divide-y divide-(--o-border)">
                {parts.map((p) => (
                    <li key={p.name} className="flex items-center gap-2.5 py-2">
                        <span
                            className="size-3 shrink-0 rounded-[4px]"
                            style={{ background: p.color }}
                        />
                        <span className="flex-1">{p.name}</span>
                        <span className="font-semibold tabular-nums">
                            {p.text ?? p.value}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
