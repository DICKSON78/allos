import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { calm } from '@/lib/calm';

/**
 * Comes up from below as if somebody lifts it towards you, and lies flat when it reaches the middle of the screen.
 * Without motion, or before the script runs, it is simply there.
 */
export function Rise({ children, className, turn = 0, tilt = 34, follow }: { children: ReactNode; className?: string; turn?: number; tilt?: number; follow?: boolean }) {
    const outer = useRef<HTMLDivElement>(null);
    const inner = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (calm()) {
            return;
        }

        const box = outer.current!;
        const card = inner.current!;
        const mouse = { x: 0, y: 0 };
        const now = { k: 1, x: 0, y: 0 };
        let frame = 0;
        let seen = false;

        const draw = () => {
            const top = box.getBoundingClientRect().top;
            const goal = Math.min(1, Math.max(0, (top - window.innerHeight * 0.22) / (window.innerHeight * 0.72)));
            now.k += (goal - now.k) * 0.12;
            now.x += (mouse.x - now.x) * 0.08;
            now.y += (mouse.y - now.y) * 0.08;
            const { k } = now;
            // It never lies quite still, like something that floats.
            const float = follow ? performance.now() / 1000 : 0;
            card.style.transform = `translate3d(0,${k * 70}px,${k * -160}px) rotateX(${k * tilt - now.y * 9 + Math.sin(float * 0.9) * 3}deg) rotateY(${k * turn + now.x * 14 + Math.sin(float * 0.6) * 6}deg)`;
            frame = seen ? requestAnimationFrame(draw) : 0;
        };
        const watch = new IntersectionObserver(
            ([e]) => {
                seen = e.isIntersecting;
                seen && !frame && (frame = requestAnimationFrame(draw));
            },
            { rootMargin: '100px' },
        );
        const move = (e: PointerEvent) => {
            if (e.pointerType === 'mouse') {
                mouse.x = (e.clientX / window.innerWidth) * 2 - 1;
                mouse.y = (e.clientY / window.innerHeight) * 2 - 1;
            }
        };
        watch.observe(box);
        follow && window.addEventListener('pointermove', move, { passive: true });

        return () => {
            seen = false;
            cancelAnimationFrame(frame);
            watch.disconnect();
            window.removeEventListener('pointermove', move);
        };
    }, [turn, tilt, follow]);

    return (
        <div ref={outer} data-own-motion className={className} style={{ perspective: 1500 }}>
            <div ref={inner} className="will-change-transform transform-3d">
                {children}
            </div>
        </div>
    );
}
