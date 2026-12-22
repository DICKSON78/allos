import { useState } from 'react';
import { technologies } from '@/data/site';
import { cn } from '@/lib/utils';

export function TechGrid() {
    const [group, setGroup] = useState('All');
    const shown = technologies
        .filter((x) => group === 'All' || x.group === group)
        .flatMap((x) => x.items.map((item) => ({ ...item, group: x.group })));

    return (
        <>
            <div
                role="group"
                aria-label="Filter technologies"
                className="flex flex-wrap justify-center gap-3"
            >
                {['All', ...technologies.map((x) => x.group)].map((name) => (
                    <button
                        key={name}
                        type="button"
                        aria-pressed={name === group}
                        onClick={() => setGroup(name)}
                        className={cn(
                            'min-w-[88px] rounded-full border px-5 py-2.5 text-lg transition',
                            name === group
                                ? 'border-brand bg-brand text-white'
                                : 'border-[#e2e8f0] bg-white text-body hover:border-brand hover:text-brand',
                        )}
                    >
                        {name}
                    </button>
                ))}
            </div>
            <ul className="mx-auto mt-12 grid max-w-[1200px] grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
                {shown.map((x) => {
                    const mask = `url(/images/tech/${x.logo}.svg) center / contain no-repeat`;

                    return (
                        <li
                            key={x.logo}
                            className="flex min-h-[200px] flex-col items-center justify-center rounded-2xl border border-[#e2e8f0] bg-white p-5 text-center lg:min-h-[240px]"
                        >
                            <span className="grid size-14 place-items-center rounded-full bg-ice">
                                <span
                                    className="size-8 bg-[#43474d]"
                                    style={{ mask, WebkitMask: mask }}
                                />
                            </span>
                            <span className="mt-5 text-xl font-semibold sm:text-2xl">
                                {x.name}
                            </span>
                            <span className="mt-1.5 text-base text-[#667085] sm:text-lg">
                                {x.group}
                            </span>
                        </li>
                    );
                })}
            </ul>
        </>
    );
}
