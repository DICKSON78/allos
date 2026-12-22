import { useState } from 'react';
import { Icon } from '@/components/icon';
import { steps } from '@/data/site';
import { cn } from '@/lib/utils';

/** The infinity sign of the Allos logo, drawn from Discovery so that each step lies further along it. */
const loop =
    'M45 6a44 44 0 0 0 0 88c20 0 35-14 55-44s35-44 55-44a44 44 0 0 1 0 88c-20 0-35-14-55-44S65 6 45 6Z';

/** Where each step sits: position in the 200 x 100 drawing, and share of the line already travelled. */
const places = [
    { x: 45, y: 6, done: 0 },
    { x: 45, y: 94, done: 24.5 },
    { x: 100, y: 50, done: 37.2 },
    { x: 155, y: 6, done: 50 },
    { x: 155, y: 94, done: 74.5 },
];

export function ProcessLoop() {
    const [active, setActive] = useState(0);
    const step = steps[active];

    return (
        <div className="grid items-center gap-14 lg:grid-cols-[1.15fr_1fr] lg:gap-20">
            <div className="px-4 py-12 sm:px-10">
                <div className="relative aspect-[2/1]">
                    <svg
                        viewBox="0 0 200 100"
                        fill="none"
                        aria-hidden="true"
                        className="absolute inset-0 size-full overflow-visible"
                    >
                        <path d={loop} stroke="#d5e3f2" strokeWidth="5" />
                        {active > 0 && (
                            <path
                                d={loop}
                                pathLength={100}
                                stroke="#109fe3"
                                strokeWidth="5"
                                style={{
                                    strokeDasharray: `${places[active].done} 100`,
                                }}
                                className="transition-[stroke-dasharray] duration-700"
                            />
                        )}
                    </svg>
                    {steps.map((s, i) => {
                        const { x, y } = places[i];

                        return (
                            <button
                                key={s.title}
                                type="button"
                                aria-pressed={i === active}
                                aria-label={`Step ${i + 1}: ${s.title}`}
                                onClick={() => setActive(i)}
                                style={{ left: `${x / 2}%`, top: `${y}%` }}
                                className="group absolute -translate-x-1/2 -translate-y-1/2 rounded-full"
                            >
                                <span
                                    className={cn(
                                        'grid size-12 place-items-center rounded-full border-2 text-xl transition sm:size-[72px] sm:text-3xl',
                                        i === active
                                            ? 'border-brand bg-brand text-white'
                                            : i < active
                                              ? 'border-cyan-brand bg-white text-cyan-brand'
                                              : 'border-[#d5e3f2] bg-white text-brand group-hover:border-cyan-brand',
                                    )}
                                >
                                    <Icon name={s.icon} />
                                </span>
                                <span
                                    className={cn(
                                        'absolute left-1/2 -translate-x-1/2 text-xs font-medium whitespace-nowrap sm:text-base',
                                        y < 50
                                            ? 'bottom-full mb-2'
                                            : 'top-full mt-2',
                                        i === active
                                            ? 'font-semibold text-brand'
                                            : 'text-body',
                                    )}
                                >
                                    {s.title}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>
            <div aria-live="polite" className="lg:min-h-[500px]">
                <div key={active} className="animate-in duration-500 fade-in">
                    <h3 className="text-3xl font-bold text-brand">
                        {step.title}
                    </h3>
                    <p className="mt-3 text-lg leading-relaxed text-body">
                        {step.text}
                    </p>
                    <dl className="mt-7 space-y-5 border-l-2 border-cyan-brand pl-6">
                        {step.points.map((p) => (
                            <div key={p.title}>
                                <dt className="font-semibold">{p.title}</dt>
                                <dd className="mt-0.5 leading-relaxed text-body">
                                    {p.text}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="mt-7 leading-relaxed">
                        <span className="font-semibold text-brand">
                            You receive:
                        </span>{' '}
                        {step.outputs.join(', ')}.
                    </p>
                </div>
            </div>
        </div>
    );
}
