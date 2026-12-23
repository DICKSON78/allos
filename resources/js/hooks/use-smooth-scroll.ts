import { router } from '@inertiajs/react';
import Lenis from 'lenis';
import { useEffect } from 'react';
import { calm } from '@/lib/calm';

/** The page glides instead of jumping from one turn of the wheel to the next, and buttons lean towards the mouse. */
export function useSmoothScroll() {
    useEffect(() => {
        if (calm()) {
            return;
        }

        const lenis = new Lenis({ autoRaf: true, lerp: 0.085, wheelMultiplier: 1.05, anchors: { offset: -90 } });
        const settle = router.on('navigate', () => {
            lenis.resize();
            lenis.scrollTo(window.scrollY, { immediate: true, force: true });
        });

        let held: HTMLElement | null = null;
        const lean = (e: PointerEvent) => {
            const button = e.pointerType === 'mouse' ? (e.target as Element).closest?.<HTMLElement>('[data-lean]') : null;

            if (held && held !== button) {
                held.style.translate = '';
            }

            held = button ?? null;

            if (button) {
                const r = button.getBoundingClientRect();
                button.style.translate = `${(e.clientX - r.left - r.width / 2) * 0.18}px ${(e.clientY - r.top - r.height / 2) * 0.3}px`;
            }
        };
        document.addEventListener('pointermove', lean, { passive: true });

        return () => {
            settle();
            lenis.destroy();
            document.removeEventListener('pointermove', lean);
        };
    }, []);
}
