import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { Donut } from '@/components/donut';
import { Icon } from '@/components/icon';
import { Film } from '@/components/site/film';
import { Room } from '@/components/site/ui';
import { Words } from '@/components/site/words';
import { calm } from '@/lib/calm';
import { onScroll } from '@/lib/on-scroll';
import { cn } from '@/lib/utils';

const step = (v: number, a: number, b: number) => {
    const x = Math.min(1, Math.max(0, (v - a) / (b - a)));

    return x * x * (3 - 2 * x);
};

/** Pieces of a line of code with their colours. */
const plain = 'text-white/85';
const word = 'text-[#8ed2f6]';
const note = 'text-[#38b6f2]';
const name = 'text-white font-semibold';
const code: [string, string][][] = [
    [['@RestController', note]],
    [['@RequestMapping', note], ['("/api/success")', plain]],
    [['@RequiredArgsConstructor', note]],
    [['public class ', word], ['SuccessController', name], [' {', plain]],
    [['', plain]],
    [['  private final ', word], ['AllosService allos;', plain]],
    [['', plain]],
    [['  @PostMapping', note]],
    [['  public ', word], ['Success ', plain], ['build', name], ['(', plain], ['@RequestBody', note], [' Idea idea) {', plain]],
    [['    return ', word], ['allos.build(idea).grow();', plain]],
    [['  }', plain]],
    [['}', plain]],
];

/** A window in which code writes itself. Scrolling flies into it, and on the other side the words are waiting. */
export function Portal({ film, title, accent, children }: { film: string; title: string; accent: number; children: ReactNode }) {
    const box = useRef<HTMLElement>(null);
    const head = useRef<HTMLHeadingElement>(null);
    const editor = useRef<HTMLDivElement>(null);
    const lines = useRef<HTMLDivElement>(null);
    const cards = useRef<HTMLDivElement>(null);
    const beyond = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const section = box.current!;

        if (calm()) {
            section.dataset.dark = '';

            return () => void delete section.dataset.dark;
        }

        const watch = new IntersectionObserver(([e]) => e.isIntersecting && section.setAttribute('data-writing', ''), { threshold: 0, rootMargin: '0px 0px -55% 0px' });
        watch.observe(section);

        const draw = () => {
            const { top, bottom } = section.getBoundingClientRect();
            const w = window.innerWidth;
            const h = window.innerHeight;

            if (top > h || bottom < 0) {
                return;
            }

            const plate = editor.current!;
            const p = -top / (h * 1.5);
            const rise = 1 - step(p, -0.6, 0.08);
            const zoom = step(p, 0.26, 0.8);
            const cover = Math.max(w / plate.offsetWidth, h / plate.offsetHeight) * 1.08;
            // From where it stands to the middle of the screen.
            const away = h / 2 - (plate.offsetTop + plate.offsetHeight / 2);
            const beside = [...cards.current!.children] as HTMLElement[];

            return () => {
                plate.style.transform = `translate3d(0,${away * zoom + rise * h * 0.16}px,0) scale(${cover ** zoom}) rotateX(${rise * 52}deg) rotateY(${(1 - zoom) * -9 * (1 - rise)}deg)`;
                plate.style.borderRadius = `${20 * (1 - zoom)}px`;
                lines.current!.style.opacity = String(1 - step(p, 0.4, 0.62));
                head.current!.style.transform = `translate3d(0,${-step(p, 0.24, 0.6) * h * 0.4}px,0)`;
                head.current!.style.opacity = String(1 - step(p, 0.3, 0.52));
                beside.forEach((card, i) => {
                    const way = i % 2 ? 1 : -1;
                    const out = step(p, 0.22, 0.6);
                    card.style.transform = `translate3d(${way * (out * 0.5 + rise * 0.18) * w}px,${rise * h * (0.2 + i * 0.12)}px,${120 + out * 260}px) rotateY(${way * -(14 + rise * 30)}deg)`;
                });
                beyond.current!.style.opacity = String(step(p, 0.66, 0.9));
                section.toggleAttribute('data-dark', zoom > 0.66);
            };
        };
        const stop = onScroll(draw);

        return () => {
            stop();
            watch.disconnect();
        };
    }, []);

    return (
        <section ref={box} data-own-motion className="relative text-white">
            <div className="sticky top-0 h-lvh overflow-hidden">
                <Room />
                <div className="absolute inset-0 perspective-[1500px] calm:hidden">
                    <h2 ref={head} className="absolute inset-x-5 top-[max(6.5rem,13vh)] text-center text-[2.6rem] text-balance leading-[1.02] font-bold tracking-[-0.035em] text-brand sm:text-6xl lg:text-[min(5vw,10.5vh)]">
                        <Words accent={accent}>{title}</Words>
                    </h2>
                    <div ref={editor} aria-hidden="true" className="absolute inset-x-0 top-[34vh] mx-auto h-[min(50vh,480px)] w-[min(88vw,820px)] overflow-hidden rounded-[20px] bg-navy will-change-transform">
                        <div ref={lines} className="flex h-full flex-col">
                            <div className="flex h-11 shrink-0 items-center gap-2 border-b border-white/10 px-5">
                                {['bg-brand', 'bg-cyan-brand', 'bg-[#8ed2f6]'].map((dot) => (
                                    <span key={dot} className={cn('size-3 rounded-full', dot)} />
                                ))}
                                <span className="ml-3 rounded-md bg-white/10 px-3 py-1 text-xs text-white/80">SuccessController.java</span>
                            </div>
                            <div className="flex flex-1 flex-col justify-center gap-[0.35vh] px-4 font-mono text-[10px] whitespace-pre sm:px-9 sm:text-base lg:text-[min(1.12rem,2.15vh)]">
                                {code.map((line, i) => (
                                    <p key={i} className="flex">
                                        <span className="w-7 shrink-0 text-white/30 sm:w-12">{i + 1}</span>
                                        <span className="code-line" style={{ animationDelay: `${i * 0.3}s` }}>
                                            {line.map(([part, look], k) => (
                                                <span key={k} className={look}>
                                                    {part}
                                                </span>
                                            ))}
                                        </span>
                                        {i === code.length - 1 && <span className="code-caret" />}
                                    </p>
                                ))}
                            </div>
                        </div>
                    </div>
                    <div ref={cards} aria-hidden="true" className="absolute inset-0 text-ink transform-3d max-md:hidden">
                        <div className="absolute top-[40vh] left-[max(2vw,calc(50%-620px))] will-change-transform">
                            <div className="hover-card w-52 rounded-2xl border border-[#dfe9f5] bg-white p-5 shadow-[0_24px_50px_-20px_#0b114759]">
                                <p className="text-sm font-semibold">Your team</p>
                                <Donut
                                    parts={[
                                        { name: 'Finance', value: 45, color: '#2c3892' },
                                        { name: 'Projects', value: 33, color: '#109fe3' },
                                        { name: 'People', value: 22, color: '#8fd0f2' },
                                    ]}
                                    thickness={16}
                                    className="mx-auto mt-3 w-28"
                                >
                                    <Icon name="Users" size={24} className="text-brand" />
                                </Donut>
                            </div>
                        </div>
                        <div className="absolute top-[54vh] right-[max(2vw,calc(50%-640px))] will-change-transform">
                            <div className="hover-card w-56 rounded-2xl border border-[#dfe9f5] bg-white p-5 shadow-[0_24px_50px_-20px_#0b114759] [animation-delay:-3s]">
                                <p className="flex items-center justify-between text-sm font-semibold">
                                    Your success <Icon name="ArrowRight" className="-rotate-45 text-cyan-brand" />
                                </p>
                                <div className="mt-4 flex h-24 items-end gap-2">
                                    {[28, 42, 38, 58, 74, 100].map((tall, i) => (
                                        <span key={tall} className={cn('growing flex-1 rounded-t-md', i % 2 ? 'bg-cyan-brand' : 'bg-brand')} style={{ height: `${tall}%`, animationDelay: `${i * 0.14}s` }} />
                                    ))}
                                </div>
                            </div>
                        </div>
                        <div className="absolute top-[78vh] left-[max(5vw,calc(50%-520px))] will-change-transform">
                            <p className="hover-card flex items-center gap-3 rounded-2xl bg-cyan-brand px-5 py-3.5 text-sm font-semibold text-white [animation-delay:-5s]">
                                <Icon name="ShieldCheck" size={22} /> Secure by design
                            </p>
                        </div>
                    </div>
                </div>
                <div ref={beyond} className="absolute inset-0 bg-navy opacity-0 calm:opacity-100">
                    <Film name={film} />
                    <div className="absolute inset-0 bg-navy/50" />
                </div>
            </div>
            <div className="relative -mt-[100lvh]">
                <div className="h-[250lvh] calm:hidden" />
                {children}
            </div>
        </section>
    );
}
