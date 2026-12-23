import type { ReactNode } from 'react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

/**
 * A small window next to a button. It is drawn above the page, so a list that scrolls cannot
 * cut it off, and it stays inside the screen.
 */
export function Popover({
    anchor,
    onClose,
    children,
    className = '',
}: {
    anchor: HTMLElement | null;
    onClose: () => void;
    children: ReactNode;
    className?: string;
}) {
    const box = useRef<HTMLDivElement>(null);
    const [place, setPlace] = useState<{ top: number; left: number } | null>(
        null,
    );

    useLayoutEffect(() => {
        if (!anchor || !box.current) {
            return;
        }

        const a = anchor.getBoundingClientRect();
        const { offsetWidth: w, offsetHeight: h } = box.current;
        const below = a.bottom + 6 + h <= window.innerHeight - 8;
        setPlace({
            top: Math.max(8, below ? a.bottom + 6 : a.top - h - 6),
            left: Math.max(8, Math.min(a.right - w, window.innerWidth - w - 8)),
        });
    }, [anchor]);

    useEffect(() => {
        const outside = (e: PointerEvent) => {
            const target = e.target as Node;

            if (!box.current?.contains(target) && !anchor?.contains(target)) {
                onClose();
            }
        };
        const key = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
                anchor?.focus();
            }
        };
        document.addEventListener('pointerdown', outside);
        document.addEventListener('keydown', key);
        window.addEventListener('resize', onClose);

        return () => {
            document.removeEventListener('pointerdown', outside);
            document.removeEventListener('keydown', key);
            window.removeEventListener('resize', onClose);
        };
    }, [anchor, onClose]);

    return createPortal(
        <div
            ref={box}
            style={{
                top: place?.top ?? 0,
                left: place?.left ?? 0,
                visibility: place ? 'visible' : 'hidden',
            }}
            className={`fixed z-50 max-w-[calc(100vw-16px)] rounded-2xl border border-(--o-border) bg-white p-1.5 text-sm text-(--o-text) shadow-lg ${className}`}
        >
            {children}
        </div>,
        document.querySelector('.app-shell') ?? document.body,
    );
}
