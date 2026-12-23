import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { Film } from '@/components/site/film';
import { calm } from '@/lib/calm';
import { onScroll } from '@/lib/on-scroll';

const SIGN = 'M100 50C80 20 65 6 45 6a44 44 0 0 0 0 88c20 0 35-14 55-44s35-44 55-44a44 44 0 0 1 0 88c-20 0-35-14-55-44Z';
const step = (v: number, a: number, b: number) => {
    const x = Math.min(1, Math.max(0, (v - a) / (b - a)));

    return x * x * (3 - 2 * x);
};

/** The sign of Allos is a pair of windows. Scrolling flies through the left one, into the film, where the words are waiting. */
export function Portal({ film, first, second, children }: { film: string; first: string; second: string; children: ReactNode }) {
    const box = useRef<HTMLElement>(null);
    const view = useRef<SVGSVGElement>(null);
    const sign = useRef<SVGGElement>(null);
    const line = useRef<SVGPathElement>(null);
    const left = useRef<HTMLParagraphElement>(null);
    const right = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        const section = box.current!;

        if (calm()) {
            section.dataset.dark = '';

            return () => void delete section.dataset.dark;
        }

        const draw = () => {
            const { top, bottom } = section.getBoundingClientRect();
            const w = window.innerWidth;
            const h = view.current!.clientHeight;

            if (top > h || bottom < 0) {
                return;
            }

            const p = -top / (window.innerHeight * 1.5);
            const zoom = step(p, 0.16, 1);
            const start = Math.min((w * 0.8) / 200, (h * 0.42) / 100);
            const end = Math.max(w, h) / 22;
            const scale = start * (end / start) ** zoom;
            // The eye moves from the crossing of the sign to the middle of its left window.
            const focus = 100 - 55 * step(p, 0.1, 0.55);

            return () => {
            sign.current!.setAttribute('transform', `translate(${w / 2} ${h / 2}) rotate(${-14 * Math.sin(Math.PI * zoom)}) scale(${scale}) translate(${-focus} -50)`);
            line.current!.style.strokeDashoffset = String(1 - step(p, -0.5, 0.06));
            view.current!.style.visibility = zoom >= 1 ? 'hidden' : '';
            const apart = step(p, 0.08, 0.5);
            const come = 1 - step(p, -0.5, 0);
            left.current!.style.transform = `translate3d(${-(apart + come * 0.35) * w * 0.8}px,0,0)`;
            right.current!.style.transform = `translate3d(${(apart + come * 0.35) * w * 0.8}px,0,0)`;
            section.toggleAttribute('data-dark', zoom > 0.72);
            };
        };

        return onScroll(draw);
    }, []);

    return (
        <section ref={box} data-own-motion className="relative bg-navy text-white">
            <div className="sticky top-0 h-lvh overflow-hidden">
                <Film name={film} />
                <div className="absolute inset-0 bg-navy/50" />
                <svg ref={view} aria-hidden="true" className="absolute inset-0 size-full calm:hidden">
                    <g ref={sign}>
                        <path d={`M-4000-4000H4000V4000H-4000Z${SIGN}`} fill="#fff" fillRule="evenodd" />
                        <path ref={line} d={SIGN} pathLength={1} strokeDasharray="1" fill="none" stroke="#109fe3" strokeWidth={5} />
                    </g>
                </svg>
                <div className="absolute inset-0 flex flex-col justify-between overflow-hidden px-5 pt-26 pb-10 text-[14vw] leading-none font-bold tracking-[-0.045em] text-brand sm:px-8 lg:text-[min(9.5vw,19vh)] calm:hidden">
                    <p ref={left}>{first}</p>
                    <p ref={right} className="text-right">
                        {second}
                    </p>
                </div>
            </div>
            <div className="relative -mt-[100lvh]">
                <div className="h-[250lvh] calm:hidden" />
                {children}
            </div>
        </section>
    );
}
