import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { Icon } from '@/components/icon';
import type { ProjectSummary } from '@/components/site/project-cards';
import { ButtonLink, SectionTitle } from '@/components/site/ui';
import { cn } from '@/lib/utils';

/**
 * Published projects as stacked cards. The background follows the colour of the card in front.
 * Without projects the section is left out.
 */
export function CaseStudies({ projects }: { projects: ProjectSummary[] }) {
    const cards = useRef<(HTMLElement | null)[]>([]);
    const [active, setActive] = useState(0);

    useEffect(() => {
        const update = () => {
            const line = window.innerHeight * 0.55;
            const passed = cards.current.filter(
                (c) => c && c.getBoundingClientRect().top < line,
            ).length;
            setActive(Math.max(0, passed - 1));
        };
        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
        };
    }, []);

    if (projects.length === 0) {
        return null;
    }

    const show = (index: number) => {
        const list = cards.current[0]?.parentElement;

        if (!list) {
            return;
        }

        // A stuck card reports where it is stuck, so its real place is worked out from the ones before it.
        const gap = parseFloat(getComputedStyle(list).rowGap) || 0;
        const before = cards.current
            .slice(0, index)
            .reduce((sum, c) => sum + (c?.offsetHeight ?? 0) + gap, 0);
        window.scrollTo({
            top:
                list.getBoundingClientRect().top +
                window.scrollY +
                before -
                100 -
                index * 22,
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches
                ? 'auto'
                : 'smooth',
        });
    };

    return (
        <section
            style={{ '--case': projects[active]?.color } as CSSProperties}
            className="relative mt-20 bg-[color-mix(in_oklab,var(--case)_78%,black)] py-20 text-white transition-[background-color] duration-700 lg:mt-28 lg:py-24"
        >
            <div aria-hidden="true" className="absolute inset-0">
                <div className="sticky top-0 h-screen max-h-full overflow-hidden">
                    <svg
                        viewBox="0 0 1920 900"
                        preserveAspectRatio="none"
                        className="size-full"
                    >
                        <path
                            d="M0 380C260 370 400 560 760 600S1500 420 1920 360V900H0Z"
                            className="fill-black/10"
                        />
                        <path
                            d="M0 690C300 560 520 580 860 680S1560 760 1920 600V900H0Z"
                            className="fill-white/5"
                        />
                    </svg>
                </div>
            </div>
            <div className="relative mx-auto w-full max-w-[1480px] px-5 sm:px-8">
                <SectionTitle eyebrow="Our projects" light>
                    Work we have delivered
                </SectionTitle>
                <div className="mt-12 lg:grid lg:grid-cols-[180px_1fr] lg:gap-8">
                    <nav
                        aria-label="Projects"
                        className="hidden self-start lg:sticky lg:top-[30vh] lg:block"
                    >
                        <ul className="space-y-5">
                            {projects.map((p, i) => (
                                <li key={p.id}>
                                    <button
                                        type="button"
                                        onClick={() => show(i)}
                                        aria-current={
                                            i === active ? 'true' : undefined
                                        }
                                        className={cn(
                                            'flex max-w-full items-center gap-2 rounded-full border px-3 py-2 text-left font-medium transition',
                                            i === active
                                                ? 'border-white bg-white text-brand'
                                                : 'border-white/25 text-white/80 hover:border-white/60 hover:text-white',
                                        )}
                                    >
                                        <span className="grid size-4 shrink-0 place-items-center rounded-full border border-current">
                                            {i === active && (
                                                <span className="size-2.5 rounded-full bg-current" />
                                            )}
                                        </span>
                                        <span className="truncate">
                                            {p.client || p.title}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    <div className="flex min-w-0 flex-col gap-8">
                        {projects.map((p, i) => (
                            <article
                                key={p.id}
                                ref={(node) => {
                                    cards.current[i] = node;
                                }}
                                style={
                                    {
                                        '--top': `${100 + i * 22}px`,
                                        '--side': `${(projects.length - 1 - i) * 12}px`,
                                        backgroundColor: p.color,
                                    } as CSSProperties
                                }
                                className="overflow-hidden rounded-[28px] border-2 border-white/15 p-6 sm:p-9 lg:mx-(--side) lg:h-[580px] lg:p-8 lg:pt-14 lg:tall:sticky lg:tall:top-(--top)"
                            >
                                <div className="grid gap-8 lg:grid-cols-[2fr_3fr] lg:gap-6 lg:px-12">
                                    <div>
                                        {p.logo_url ? (
                                            <img
                                                src={p.logo_url}
                                                alt={p.client ?? ''}
                                                className="h-12 max-w-full object-contain object-left"
                                            />
                                        ) : (
                                            <p className="text-2xl font-semibold">
                                                {p.client || p.category}
                                            </p>
                                        )}
                                        <ul className="mt-6 flex flex-wrap gap-3">
                                            {(p.services?.length
                                                ? p.services
                                                : p.technologies
                                            ).map((x) => (
                                                <li
                                                    key={x}
                                                    className="rounded-full border border-white/20 bg-white/10 px-4 py-1.5"
                                                >
                                                    {x}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                    <div>
                                        <h3 className="text-2xl leading-snug font-semibold">
                                            <Link
                                                href={`/projects/${p.slug}`}
                                                className="hover:underline"
                                            >
                                                {p.title}
                                            </Link>
                                        </h3>
                                        <p className="mt-4 text-lg leading-relaxed text-white/80">
                                            {p.summary}
                                        </p>
                                    </div>
                                </div>
                                {p.image_url ? (
                                    <img
                                        src={p.image_url}
                                        alt=""
                                        loading="lazy"
                                        className="mt-8 w-full rounded-xl bg-white object-cover object-top lg:h-[380px]"
                                    />
                                ) : (
                                    <Screen color={p.color} />
                                )}
                            </article>
                        ))}
                    </div>
                </div>
                <div className="mt-14 text-center">
                    <ButtonLink href="/projects" variant="white">
                        View all projects <Icon name="ArrowRight" />
                    </ButtonLink>
                </div>
            </div>
        </section>
    );
}

/** Stands in until the project has a picture. */
function Screen({ color }: { color: string }) {
    return (
        <div
            aria-hidden="true"
            className="mt-8 grid h-64 grid-cols-[22%_1fr] gap-5 rounded-xl bg-white p-5 lg:h-[380px]"
        >
            <div className="space-y-3 rounded-lg bg-mist p-4">
                <span
                    className="block h-6 w-2/3 rounded"
                    style={{ backgroundColor: color }}
                />
                {[80, 65, 72, 58].map((w) => (
                    <span
                        key={w}
                        className="block h-3 rounded-full bg-[#dbe5f3]"
                        style={{ width: `${w}%` }}
                    />
                ))}
            </div>
            <div className="flex min-w-0 flex-col gap-5">
                <div className="grid grid-cols-3 gap-4">
                    {[0, 1, 2].map((i) => (
                        <span key={i} className="h-16 rounded-lg bg-mist" />
                    ))}
                </div>
                <div className="flex flex-1 items-end gap-3 rounded-lg bg-mist p-5">
                    {[40, 62, 50, 78, 60, 92, 74, 84].map((h, i) => (
                        <span
                            key={i}
                            className="flex-1 rounded-t"
                            style={{
                                height: `${h}%`,
                                backgroundColor: color,
                                opacity: i % 2 ? 0.9 : 0.35,
                            }}
                        />
                    ))}
                </div>
            </div>
        </div>
    );
}
