import { useEffect } from 'react';
import { calm } from '@/lib/calm';

const parts = 'main h2, main h2 + p, main article, main li, main dl > div, main form, main h3, main p, footer .grid > div';

/** What lies below the first screen comes in when somebody reaches it, one after the other. Without this script everything is simply there. */
export function useEntrances(path: string) {
    useEffect(() => {
        if (calm()) {
            return;
        }

        const all = [...document.querySelectorAll<HTMLElement>(parts)].filter((el) => !el.closest('[data-own-motion], [aria-hidden=true], nav') && !el.querySelector('[data-words]') && el.getBoundingClientRect().top > window.innerHeight);
        // Only the outer one of two that lie in each other.
        const chosen: HTMLElement[] = [];

        for (const el of all) {
            if (!el.parentElement!.closest('[data-wait]')) {
                el.dataset.wait = '';
                chosen.push(el);
            }
        }

        const watch = new IntersectionObserver(
            (entries) => {
                entries
                    .filter((e) => e.isIntersecting || e.boundingClientRect.top < 0)
                    .forEach((e, i) => {
                        const el = e.target as HTMLElement;
                        watch.unobserve(el);
                        el.style.setProperty('--turn', `${Math.min(i, 7) * 80}ms`);
                        el.dataset.come = '';
                        delete el.dataset.wait;
                        window.setTimeout(() => {
                            delete el.dataset.come;
                            el.style.removeProperty('--turn');
                        }, 1700);
                    });
            },
            { rootMargin: '0px 0px -8% 0px' },
        );
        chosen.forEach((el) => watch.observe(el));

        return () => {
            watch.disconnect();
            chosen.forEach((el) => {
                delete el.dataset.wait;
                delete el.dataset.come;
            });
        };
    }, [path]);
}
