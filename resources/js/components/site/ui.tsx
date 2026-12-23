import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { cn } from '@/lib/utils';

export function Container({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('mx-auto w-full max-w-7xl px-5 sm:px-8', className)}>
            {children}
        </div>
    );
}

/** The background of the website: white, with faint squares and the sky in the upper right corner. Its section needs a position. */
export function Room() {
    return (
        <div aria-hidden="true" className="bg-room absolute inset-0">
            <div className="absolute inset-0 bg-grid mask-b-from-20%" />
        </div>
    );
}

export function Eyebrow({ children }: { children: ReactNode }) {
    return (
        <p className="text-sm font-semibold tracking-[0.18em] text-cyan-brand uppercase">
            {children}
        </p>
    );
}

const buttonStyles = {
    primary:
        'bg-brand text-white hover:bg-[#232d78]',
    cyan: 'bg-cyan-brand text-white hover:bg-[#0c8cc9]',
    outline:
        'border border-[#d5dbee] bg-white text-brand hover:border-brand/40 hover:bg-ice',
    white: 'bg-white text-brand hover:bg-ice',
    ghost: 'border border-white/40 text-white hover:bg-white/10',
};

export function ButtonLink({
    href,
    variant = 'primary',
    size = 'md',
    children,
    className,
}: {
    href: string;
    variant?: keyof typeof buttonStyles;
    size?: 'sm' | 'md';
    children: ReactNode;
    className?: string;
}) {
    const styles = cn(
        'inline-flex items-center justify-center gap-2.5 rounded-xl font-semibold transition duration-300 ease-out focus-visible:ring-2 focus-visible:ring-cyan-brand focus-visible:ring-offset-2 focus-visible:outline-none',
        size === 'md' ? 'px-7 py-4 text-base' : 'px-5 py-3 text-sm',
        buttonStyles[variant],
        className,
    );

    return href.startsWith('mailto:') ? (
        <a href={href} data-lean className={styles}>
            {children}
        </a>
    ) : (
        <Link href={href} data-lean className={styles}>
            {children}
        </Link>
    );
}

export function ArrowLink({
    href,
    children,
    className,
}: {
    href: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'group inline-flex items-center gap-2 font-semibold text-cyan-brand hover:text-brand',
                className,
            )}
        >
            {children}
            <Icon
                name="ArrowRight"
                weight="bold"
                className="transition group-hover:translate-x-1"
            />
        </Link>
    );
}

export function Infinity({
    className,
    width = 7,
}: {
    className?: string;
    width?: number;
}) {
    return (
        <svg
            viewBox="0 0 200 100"
            fill="none"
            stroke="currentColor"
            strokeWidth={width}
            aria-hidden="true"
            className={cn('overflow-visible', className)}
        >
            <path d="M100 50C80 20 65 6 45 6a44 44 0 0 0 0 88c20 0 35-14 55-44s35-44 55-44a44 44 0 0 1 0 88c-20 0-35-14-55-44Z" />
        </svg>
    );
}
