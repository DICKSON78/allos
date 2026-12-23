import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { Room } from '@/components/site/ui';
import { calm } from '@/lib/calm';
import { onScroll } from '@/lib/on-scroll';
import { cn } from '@/lib/utils';

const thrifty = () => !!(navigator as Navigator & { connection?: { saveData?: boolean; effectiveType?: string } }).connection?.saveData;

/** A silent film behind the words. It downloads when it comes near, plays only while somebody sees it, and stays a picture for people who want less motion or less data. */
export function Film({ name, className }: { name: string; className?: string }) {
    const ref = useRef<HTMLVideoElement>(null);

    useEffect(() => {
        const video = ref.current!;

        if (calm() || thrifty()) {
            return;
        }

        const watch = new IntersectionObserver(
            ([e]) => {
                if (e.isIntersecting) {
                    video.src ||= `/videos/${name}.mp4`;
                    video.play().catch(() => {});
                } else {
                    video.pause();
                }
            },
            { rootMargin: '200px' },
        );
        watch.observe(video);

        return () => watch.disconnect();
    }, [name]);

    return <video ref={ref} poster={`/videos/${name}.webp`} muted loop playsInline preload="none" aria-hidden="true" tabIndex={-1} className={cn('absolute inset-0 size-full object-cover', className)} />;
}

/** Words, and below them a film that starts as a card and opens until it is as wide as the page. */
export function FilmBand({ name, children, className }: { name: string; children: ReactNode; className?: string }) {
    const plate = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (calm()) {
            return;
        }

        const draw = () => {
            const top = plate.current!.getBoundingClientRect().top;
            const k = Math.min(1, Math.max(0, (top / window.innerHeight - 0.12) / 0.75));

            return () => {
                plate.current!.style.clipPath = k ? `inset(${k * 9}% ${k * 16}% 0 round ${k * 48}px)` : '';
                plate.current!.style.setProperty('--zoom', String(1 + k * 0.25));
            };
        };

        return onScroll(draw);
    }, []);

    return (
        <section className={cn('relative', className)}>
            <Room />
            <div className="relative">{children}</div>
            <div ref={plate} className="relative h-[56svh] overflow-hidden lg:h-[86svh]">
                <Film name={name} className="scale-(--zoom,1)" />
            </div>
        </section>
    );
}
