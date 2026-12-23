import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Container, Infinity, Room } from '@/components/site/ui';
import { calm } from '@/lib/calm';
import { onScroll } from '@/lib/on-scroll';
import { cn } from '@/lib/utils';
import type { Engine, Place } from './engine';
import type { ShapeName } from './shapes';


/** The moving picture. It loads after the words, runs only while somebody sees it, and leaves a plain sign when 3D does not work. */
function Picture({ wide, narrow, progress, leaves }: { wide: Place[]; narrow: Place[]; progress: () => number; leaves?: boolean }) {
    const box = useRef<HTMLDivElement>(null);
    const read = useRef(progress);
    const places = useRef({ wide, narrow });
    const [state, setState] = useState<'waiting' | 'ready' | 'failed'>('waiting');

    useEffect(() => {
        const holder = box.current!;
        let engine: Engine | undefined;
        let canvas: HTMLCanvasElement | undefined;
        let gone = false;
        let seen = false;
        let loading = false;

        const play = () => engine?.play(seen && !document.hidden);
        const scroll = () => {
            if (seen && engine) {
                engine.go(read.current());
                leaves && engine.leave(Math.min(1, Math.max(0, (-holder.getBoundingClientRect().top / holder.clientHeight - 0.12) / 0.75)));
            }
        };
        const hit = (e: PointerEvent) => {
            if (engine && holder.closest('section')!.contains(e.target as Node)) {
                engine.point((e.clientX / window.innerWidth) * 2 - 1, (e.clientY / window.innerHeight) * 2 - 1);
                engine.hit();
            }
        };
        const point = (e: PointerEvent) => e.pointerType === 'mouse' && engine?.point((e.clientX / window.innerWidth) * 2 - 1, (e.clientY / window.innerHeight) * 2 - 1);
        const load = async () => {
            loading = true;

            try {
                const { createEngine } = await import('./engine');

                if (gone) {
                    return;
                }

                canvas = document.createElement('canvas');
                canvas.className = 'block size-full';
                holder.append(canvas);
                engine = createEngine(canvas, places.current, calm(), () => setState('ready'));
                engine.go(read.current());
                play();
            } catch {
                canvas?.remove();
                gone || setState('failed');
            }
        };
        const watch = new IntersectionObserver(
            ([entry]) => {
                seen = entry.isIntersecting;
                seen && !loading && void load();
                scroll();
                play();
            },
            { rootMargin: '150px' },
        );
        watch.observe(holder);
        const stop = onScroll(scroll);
        window.addEventListener('pointermove', point, { passive: true });
        window.addEventListener('pointerdown', hit, { passive: true });
        document.addEventListener('visibilitychange', play);

        return () => {
            gone = true;
            watch.disconnect();
            stop();
            window.removeEventListener('pointermove', point);
            window.removeEventListener('pointerdown', hit);
            document.removeEventListener('visibilitychange', play);
            engine?.dispose();
            canvas?.remove();
        };
    }, [leaves]);

    return (
        <div aria-hidden="true" className="absolute inset-0 overflow-hidden">
            <Room />
            <div ref={box} className={cn('relative size-full transition-opacity duration-1000', state === 'ready' ? 'opacity-100' : 'opacity-0')} />
            {state === 'failed' && <Infinity className="absolute top-1/2 right-[6%] w-2/5 -translate-y-1/2 text-cyan-brand/40 max-lg:hidden" width={8} />}
        </div>
    );
}

export type Act = { shape: ShapeName; side?: 'left' | 'right' | 'center'; content: ReactNode };

/** One scene that stays while the words pass by. Each act has its own shape. */
export function Story({ acts }: { acts: Act[] }) {
    const parts = useRef<(HTMLDivElement | null)[]>([]);

    /** Act 2.5 means halfway between the third and the fourth. */
    const progress = () => {
        const middle = window.innerHeight / 2;
        const centers = parts.current.map((el) => {
            const r = el!.getBoundingClientRect();

            return r.top + r.height / 2;
        });
        const after = centers.findIndex((c) => c > middle);

        return after === 0 ? 0 : after < 0 ? centers.length - 1 : after - 1 + (middle - centers[after - 1]) / (centers[after] - centers[after - 1]);
    };

    useEffect(() => {
        if (calm()) {
            return;
        }

        // The words of an act fade while the blocks move, so they never fight each other.
        const fade = () => {
            const now = progress();

            return () => parts.current.forEach((el, i) => {
                el?.style.setProperty('--seen', String(Math.min(1, Math.max(0, 1.75 - Math.abs(now - i) * 2.7))));
                el?.style.setProperty('--way', String(Math.max(-1, Math.min(1, i - now))));
            });
        };

        return onScroll(fade);
    }, []);

    return (
        <section data-own-motion className="relative -mt-[77px] bg-white">
            <div className="sticky top-0 h-lvh">
                <Picture
                    wide={acts.map((a) => ({ shape: a.shape, x: a.side === 'right' ? -0.235 : a.side === 'center' ? 0 : 0.235, y: a.side === 'center' ? -0.17 : 0.02 }))}
                    narrow={acts.map((a, i) => ({ shape: a.shape, x: 0, y: i === 0 || a.side === 'center' ? -0.28 : -0.2 }))}
                    progress={progress}
                />
            </div>
            <div className="pointer-events-none relative -mt-[100lvh]">
                {acts.map((act, i) => (
                    <div
                        key={act.shape}
                        ref={(el) => {
                            parts.current[i] = el;
                        }}
                        className={cn('flex items-end', i ? 'min-h-[130svh] pb-[calc(15svh+3rem)] lg:min-h-[135svh]' : 'min-h-svh pt-24 pb-10', act.side === 'center' ? 'lg:pb-[26svh]' : 'lg:items-center lg:pb-0')}
                    >
                        <Container>
                            <div className={cn('story-words pointer-events-auto max-w-[560px] opacity-(--seen,1) focus-within:opacity-100', act.side === 'right' && 'lg:ml-auto lg:max-w-[500px] min-[1500px]:-mr-20 min-[1800px]:-mr-36', act.side === 'center' && 'lg:mx-auto lg:max-w-3xl lg:text-center')}>{act.content}</div>
                        </Container>
                    </div>
                ))}
            </div>
        </section>
    );
}

/** One shape beside the words, for the top of a page or its end. */
export function Stage({ shape, children, className }: { shape: ShapeName; children: ReactNode; className?: string }) {
    return (
        <section data-own-motion className={cn('relative overflow-hidden bg-white', className)}>
            <Picture wide={[{ shape, x: 0.235, y: 0.02 }]} narrow={[{ shape, x: 0, y: -0.2 }]} progress={() => 0} leaves />
            <Container className="relative">{children}</Container>
        </section>
    );
}
