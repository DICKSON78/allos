import { technologies } from '@/data/site';
import { cn } from '@/lib/utils';

/** The stack drawn as the layers of a system, from the screen down to the servers. */
export function TechLayers({ dark }: { dark?: boolean }) {
    return (
        <ul
            className={cn(
                'overflow-hidden rounded-3xl border',
                dark
                    ? 'divide-y divide-white/10 border-white/15 bg-white/5'
                    : 'divide-y divide-[#dfe6f0] border-[#dfe6f0] bg-mist',
            )}
        >
            {technologies.map((layer) => (
                <li
                    key={layer.group}
                    className="grid gap-4 p-6 sm:grid-cols-[190px_1fr] sm:gap-8 sm:px-8"
                >
                    <div>
                        <h3
                            className={cn(
                                'text-lg font-semibold',
                                !dark && 'text-brand',
                            )}
                        >
                            {layer.group}
                        </h3>
                        <p
                            className={cn(
                                'mt-1 text-sm leading-relaxed',
                                dark ? 'text-white/70' : 'text-body',
                            )}
                        >
                            {layer.text}
                        </p>
                    </div>
                    <ul className="flex flex-wrap content-center gap-2.5">
                        {layer.items.map((x, i) => (
                            <li
                                key={x.logo}
                                className="flex items-center gap-2.5 rounded-xl bg-white px-4 py-2.5 font-medium text-ink"
                            >
                                {/* The shape of the logo, in our colours */}
                                <span aria-hidden="true" className={cn('size-6 shrink-0 bg-current mask-contain mask-center mask-no-repeat', i % 2 ? 'text-cyan-brand' : 'text-brand')} style={{ maskImage: `url(/images/tech/${x.logo}.svg)` }} />
                                {x.name}
                            </li>
                        ))}
                    </ul>
                </li>
            ))}
        </ul>
    );
}
