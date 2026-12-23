import { useEffect, useRef } from 'react';
import { calm } from '@/lib/calm';
import { cn } from '@/lib/utils';

/** Very large words that walk across the page, faster and leaning when somebody scrolls. */
export function Drift({ rows }: { rows: { words: string[]; className?: string }[] }) {
    const box = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (calm()) {
            return;
        }

        const lines = [...box.current!.children] as HTMLElement[];
        const at = lines.map(() => 0);
        let halves = lines.map((l) => l.scrollWidth / 2);
        let frame = 0;
        let last = performance.now();
        let y = window.scrollY;
        let speed = 0;

        const draw = (now: number) => {
            const delta = Math.min(0.05, (now - last) / 1000);
            const moved = window.scrollY - y;
            last = now;
            y = window.scrollY;
            speed += (moved - speed) * 0.12;
            lines.forEach((line, i) => {
                const way = i % 2 ? 1 : -1;
                at[i] = (at[i] + way * (delta * 70 + speed * 1.1)) % halves[i];
                const x = at[i] > 0 ? at[i] - halves[i] : at[i];
                line.style.transform = `translate3d(${x}px,0,0) skewX(${Math.max(-14, Math.min(14, -speed * 0.35))}deg)`;
            });
            frame = requestAnimationFrame(draw);
        };
        const watch = new IntersectionObserver(([e]) => {
            cancelAnimationFrame(frame);

            if (e.isIntersecting) {
                halves = lines.map((l) => l.scrollWidth / 2);
                last = performance.now();
                y = window.scrollY;
                frame = requestAnimationFrame(draw);
            }
        });
        watch.observe(box.current!);

        return () => {
            cancelAnimationFrame(frame);
            watch.disconnect();
        };
    }, []);

    return (
        <div ref={box} aria-hidden="true" className="overflow-hidden py-14 select-none lg:py-20">
            {rows.map((row, i) => (
                <div key={i} className={cn('flex w-max text-[17vw] leading-[1.08] font-bold tracking-[-0.04em] whitespace-nowrap will-change-transform lg:text-[11vw]', row.className)}>
                    {[...row.words, ...row.words].map((w, k) => (
                        <span key={k} className="pr-[0.45em]">
                            {w}
                        </span>
                    ))}
                </div>
            ))}
        </div>
    );
}
