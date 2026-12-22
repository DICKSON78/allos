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

export function Eyebrow({ children }: { children: ReactNode }) {
    return (
        <p className="text-sm font-semibold tracking-[0.18em] text-cyan-brand uppercase">
            {children}
        </p>
    );
}

export function SectionTitle({
    eyebrow,
    children,
    light,
}: {
    eyebrow: string;
    children: ReactNode;
    light?: boolean;
}) {
    return (
        <div className="text-center">
            <p
                className={cn(
                    'text-sm font-semibold tracking-[0.12em] uppercase',
                    light ? 'text-white/75' : 'text-cyan-brand',
                )}
            >
                {eyebrow}
            </p>
            <h2
                className={cn(
                    'mt-2 text-[32px] leading-[1.2] font-semibold sm:text-[38px]',
                    light ? 'text-white' : 'text-ink',
                )}
            >
                {children}
            </h2>
        </div>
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
        'inline-flex items-center justify-center gap-2.5 rounded-xl font-semibold transition focus-visible:ring-2 focus-visible:ring-cyan-brand focus-visible:ring-offset-2 focus-visible:outline-none',
        size === 'md' ? 'px-7 py-4 text-base' : 'px-5 py-3 text-sm',
        buttonStyles[variant],
        className,
    );

    return href.startsWith('mailto:') ? (
        <a href={href} className={styles}>
            {children}
        </a>
    ) : (
        <Link href={href} className={styles}>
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
            className={className}
        >
            <path d="M100 50C80 20 65 6 45 6a44 44 0 0 0 0 88c20 0 35-14 55-44s35-44 55-44a44 44 0 0 1 0 88c-20 0-35-14-55-44Z" />
        </svg>
    );
}

export function PageHero({
    eyebrow,
    title,
    text,
}: {
    eyebrow: string;
    title: string;
    text: string;
}) {
    return (
        <section className="relative overflow-hidden bg-linear-to-b from-ice to-white">
            <div className="absolute inset-0 bg-grid mask-b-from-20%" />
            <Container className="relative py-20 lg:py-28">
                <Eyebrow>{eyebrow}</Eyebrow>
                <h1 className="mt-4 max-w-3xl text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.1]">
                    {title}
                </h1>
                <p className="mt-6 max-w-2xl text-lg leading-relaxed text-body">
                    {text}
                </p>
            </Container>
        </section>
    );
}

export function CallToAction() {
    return (
        <section className="bg-white py-16 lg:py-28">
            <Container>
                <div className="relative overflow-hidden rounded-[2rem] bg-brand px-7 py-14 text-white sm:px-16 sm:py-20">
                    <div className="absolute inset-0 bg-grid [--grid:#ffffff0d]" />
                    <Infinity
                        className="absolute top-1/2 -right-20 hidden w-[540px] -translate-y-1/2 text-white/20 lg:block"
                        width={7}
                    />
                    <div className="relative max-w-[690px]">
                        <h2 className="text-4xl font-bold tracking-tight sm:text-5xl sm:leading-none">
                            Let’s Build Something That Matters.
                        </h2>
                        <p className="mt-6 text-lg leading-relaxed text-white/85">
                            Share your vision or operational challenge — our
                            engineers will help you shape the right technology
                            solution.
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <ButtonLink href="/contact" variant="white">
                                Start a Project <Icon name="ArrowRight" />
                            </ButtonLink>
                            <ButtonLink
                                href="mailto:info@allos.co.tz"
                                variant="ghost"
                            >
                                <Icon name="EnvelopeSimple" /> info@allos.co.tz
                            </ButtonLink>
                        </div>
                    </div>
                </div>
            </Container>
        </section>
    );
}
