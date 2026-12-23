import { Fragment, useEffect, useRef } from 'react';
import { cn } from '@/lib/utils';

/** A heading whose words stand up one after the other when somebody reaches it. Accent: how many words at the end are cyan. */
export function Words({ children, className, accent = 0 }: { children: string; className?: string; accent?: number }) {
    const ref = useRef<HTMLSpanElement>(null);

    useEffect(() => {
        const el = ref.current!;
        const watch = new IntersectionObserver(
            ([e]) => {
                if (e.isIntersecting) {
                    el.dataset.words = 'up';
                    watch.disconnect();
                }
            },
            { rootMargin: '0px 0px -12% 0px' },
        );
        watch.observe(el);

        return () => watch.disconnect();
    }, []);

    return (
        <span ref={ref} data-words="" className={cn('block', className)}>
            {children.split(' ').map((word, i, all) => (
                <Fragment key={i}>
                    {i > 0 && ' '}
                    <span className={cn('word', i >= all.length - accent && 'text-cyan-brand')}>
                        <span style={{ transitionDelay: `${i * 65}ms` }}>{word}</span>
                    </span>
                </Fragment>
            ))}
        </span>
    );
}
