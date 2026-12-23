import { Icon } from '@/components/icon';
import { Rise } from '@/components/site/motion';
import { ArrowLink, Container } from '@/components/site/ui';
import type { Topic } from '@/data/site';
import { cn } from '@/lib/utils';

export function Topics({ topics }: { topics: Topic[] }) {
    return (
        <Container className="divide-y divide-[#e2e8f0]">
            {topics.map((t, i) => (
                <section
                    key={t.id}
                    id={t.id}
                    className="grid scroll-mt-24 gap-8 py-14 lg:grid-cols-2 lg:gap-16 lg:py-20"
                >
                    <div>
                        <span className="grid size-14 place-items-center rounded-2xl bg-ice text-2xl text-cyan-brand">
                            <Icon name={t.icon} />
                        </span>
                        <h2 className="mt-6 text-3xl font-bold tracking-tight text-brand">
                            {t.title}
                        </h2>
                        <p className="mt-4 text-lg leading-relaxed text-body">
                            {t.text}
                        </p>
                        <ArrowLink
                            href={`/contact?service=${encodeURIComponent(t.title)}`}
                            className="mt-6"
                        >
                            Talk to us about this
                        </ArrowLink>
                    </div>
                    <Rise turn={i % 2 ? 16 : -16} className="self-center">
                    <ul className="rounded-3xl border border-[#e2e8f0] bg-[#f7faff] p-7 sm:p-9">
                        {t.points.map((p, row) => (
                            <li
                                key={p}
                                className={cn(
                                    'flex items-center gap-3 py-3 font-medium',
                                    row > 0 && 'border-t border-[#eef2f8]',
                                )}
                            >
                                <Icon
                                    name="CheckCircle"
                                    className="text-cyan-brand"
                                />
                                {p}
                            </li>
                        ))}
                    </ul>
                    </Rise>
                </section>
            ))}
        </Container>
    );
}
