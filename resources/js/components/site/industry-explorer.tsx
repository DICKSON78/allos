import { useState } from 'react';
import { Icon } from '@/components/icon';
import { ButtonLink } from '@/components/site/ui';
import { industries } from '@/data/site';
import { cn } from '@/lib/utils';

/** A list of industries beside one panel that explains the chosen one. On phones the text opens in the list. */
export function IndustryExplorer() {
    const [active, setActive] = useState(0);
    const current = industries[active];

    return (
        <div className="grid gap-8 lg:grid-cols-[1fr_1.05fr] lg:gap-14">
            <ul className="border-t border-[#dfe6f0]">
                {industries.map((x, i) => (
                    <li key={x.id} className="border-b border-[#dfe6f0]">
                        <button
                            type="button"
                            aria-pressed={i === active}
                            onClick={() => setActive(i)}
                            onMouseEnter={() => setActive(i)}
                            className={cn(
                                'flex w-full items-center gap-4 py-4 text-left text-lg transition-[padding,color] duration-300',
                                i === active
                                    ? 'font-semibold text-brand lg:pl-4'
                                    : 'text-body',
                            )}
                        >
                            <Icon
                                name={x.icon}
                                size={24}
                                className="text-cyan-brand"
                            />
                            <span className="flex-1">{x.title}</span>
                            <Icon
                                name="ArrowRight"
                                className={cn(
                                    'text-cyan-brand transition',
                                    i === active
                                        ? 'max-lg:rotate-90'
                                        : 'opacity-0 max-lg:opacity-100',
                                )}
                            />
                        </button>
                        {i === active && (
                            <p className="pr-8 pb-5 pl-10 leading-relaxed text-body lg:hidden">
                                {x.text}
                            </p>
                        )}
                    </li>
                ))}
            </ul>
            <div className="relative hidden min-h-[480px] flex-col justify-end overflow-hidden rounded-[2rem] bg-brand p-12 text-white lg:flex">
                <div className="absolute inset-0 bg-grid [--grid:#ffffff0f]" />
                <Icon
                    key={current.id}
                    name={current.icon}
                    size={330}
                    className="absolute -top-8 -right-10 animate-in text-white/20 duration-500 fade-in"
                />
                <div className="relative" aria-live="polite">
                    <h3 className="text-3xl font-bold">{current.title}</h3>
                    <p className="mt-4 max-w-md text-lg leading-relaxed text-white/85">
                        {current.text}
                    </p>
                </div>
                <ButtonLink
                    href="/contact"
                    variant="white"
                    size="sm"
                    className="relative mt-8 self-start"
                >
                    Talk about your sector <Icon name="ArrowRight" />
                </ButtonLink>
            </div>
        </div>
    );
}
