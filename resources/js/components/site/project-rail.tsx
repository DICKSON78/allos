import { useEffect, useRef } from 'react';
import { Icon } from '@/components/icon';
import { Film } from '@/components/site/film';
import type { ProjectSummary } from '@/components/site/project-showcase';
import { ArrowLink, ButtonLink, Room } from '@/components/site/ui';
import { Words } from '@/components/site/words';
import { calm } from '@/lib/calm';
import { onScroll } from '@/lib/on-scroll';

const panel = 'relative flex shrink-0 flex-col justify-center px-5 sm:px-8 lg:h-full';

/** On a wide screen the page stands still and the projects pass by from the side. On a phone they follow each other. */
export function ProjectRail({ projects }: { projects: ProjectSummary[] }) {
    const box = useRef<HTMLElement>(null);
    const track = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const wide = window.matchMedia('(min-width: 1024px)');

        if (calm()) {
            return;
        }

        const section = box.current!;
        const rail = track.current!;
        const panels = [...rail.children] as HTMLElement[];
        const length = () => rail.scrollWidth - window.innerWidth;

        const draw = () => {
            const r = section.getBoundingClientRect();

            if (!wide.matches || r.top > window.innerHeight || r.bottom < 0) {
                return;
            }

            const x = Math.min(length(), Math.max(0, -r.top));
            const offs = panels.map((el) => {
                const off = (el.offsetLeft + el.offsetWidth / 2 - x - window.innerWidth / 2) / window.innerWidth;

                return String(Math.max(-1.2, Math.min(1.2, off)));
            });

            return () => {
                rail.style.transform = `translate3d(${-x}px,0,0)`;
                panels.forEach((el, i) => el.style.setProperty('--off', offs[i]));
            };
        };
        const size = () => {
            section.style.height = wide.matches ? `${length() + window.innerHeight}px` : '';
            draw()?.();
        };
        // Somebody who walks through the links with the keyboard gets the panel in front.
        const show = (e: FocusEvent) => {
            const el = panels.find((p) => p.contains(e.target as Node));

            if (el && wide.matches && (e.target as HTMLElement).matches(':focus-visible')) {
                rail.parentElement!.scrollLeft = 0;
                window.scrollTo({ top: section.offsetTop + Math.min(length(), Math.max(0, el.offsetLeft + el.offsetWidth / 2 - window.innerWidth / 2)), behavior: 'instant' });
            }
        };
        const watch = new ResizeObserver(size);
        watch.observe(rail);
        const stop = onScroll(draw);
        window.addEventListener('resize', size);
        rail.addEventListener('focusin', show);

        return () => {
            watch.disconnect();
            section.style.height = '';
            rail.style.transform = '';
            stop();
            window.removeEventListener('resize', size);
            rail.removeEventListener('focusin', show);
        };
    }, []);

    return (
        <section ref={box} data-own-motion className="relative">
            <div className="lg:sticky lg:top-0 lg:h-screen lg:overflow-hidden calm:lg:static calm:lg:h-auto">
                <Room />
                <div ref={track} className="relative flex flex-col gap-20 pb-20 will-change-transform lg:h-full lg:w-max lg:flex-row lg:gap-0 lg:pb-0 calm:lg:h-auto calm:lg:w-full calm:lg:flex-col calm:lg:gap-20 calm:lg:py-24">
                    <div className={`${panel} gap-10 pt-24 lg:w-screen lg:flex-row lg:items-center lg:justify-between lg:gap-[3vw] lg:px-[6vw] lg:pt-16`}>
                        <div className="lg:w-[44vw]">
                            <h2 className="text-5xl leading-none font-bold tracking-[-0.03em] text-brand sm:text-7xl lg:text-[min(6.6vw,15vh)]">
                                <Words accent={2}>Systems we have built</Words>
                            </h2>
                            <p className="mt-7 max-w-md text-lg leading-relaxed text-body">Software and systems designed, built and supported by the Allos team.</p>
                        </div>
                        <div className="rail-screen w-full lg:w-[40vw]">
                            <div className="relative h-[46svh] overflow-hidden rounded-[2rem] lg:h-[66vh]">
                                <Film name="clinic" />
                            </div>
                        </div>
                    </div>
                    {projects.map((p) => (
                        <article key={p.id} className={`${panel} lg:w-[92vw] lg:flex-row lg:items-center lg:justify-start lg:gap-[4vw] calm:lg:w-full`}>
                            <div className="rail-screen w-full lg:w-[52vw]">
                                <div className="overflow-hidden rounded-2xl border border-[#dfe6f0] bg-white shadow-[0_24px_50px_-20px_#0b114759]">
                                    <div className="flex h-9 items-center gap-2 bg-mist px-4 text-xs font-medium text-body">
                                        {[0, 1, 2].map((dot) => (
                                            <span key={dot} className="size-2.5 rounded-full bg-[#cbd5e1]" />
                                        ))}
                                        <span className="ml-2">{p.title}</span>
                                    </div>
                                    {p.image_url ? (
                                        <img src={p.image_url} alt={`${p.title} on a computer screen`} loading="lazy" className="aspect-[16/9] w-full object-cover object-left-top" />
                                    ) : (
                                        <span className="grid aspect-[16/9] place-items-center text-6xl text-brand/40">
                                            <Icon name="Code" />
                                        </span>
                                    )}
                                </div>
                            </div>
                            <div className="rail-words mt-8 lg:mt-0 lg:w-[27vw]">
                                <p className="font-medium text-cyan-brand">{[p.category, p.client].filter(Boolean).join(' · ')}</p>
                                <h3 className="mt-2 text-5xl leading-none font-bold tracking-[-0.03em] text-brand lg:text-[5vw]">{p.title}</h3>
                                <p className="mt-5 text-lg leading-relaxed text-body">{p.summary}</p>
                                <ArrowLink href={`/projects/${p.slug}`} className="mt-7 text-lg">
                                    See {p.title}
                                </ArrowLink>
                            </div>
                        </article>
                    ))}
                    <div className={`${panel} items-start lg:w-[62vw]`}>
                        <p className="max-w-2xl text-4xl leading-[1.05] font-bold tracking-[-0.03em] text-brand sm:text-6xl">Yours could be the next one.</p>
                        <div className="mt-9 flex flex-wrap gap-3">
                            <ButtonLink href="/projects" variant="cyan">
                                View all projects <Icon name="ArrowRight" />
                            </ButtonLink>
                            <ButtonLink href="/contact">
                                Start a Project
                            </ButtonLink>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
