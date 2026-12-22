import { Head } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ArrowLink, Container } from '@/components/site/ui';

type Props = {
    project: {
        title: string;
        client: string | null;
        category: string | null;
        summary: string;
        body: string | null;
        services: string[] | null;
        technologies: string[];
        url: string | null;
        image_url: string | null;
    };
};

export default function Project({ project: p }: Props) {
    const facts = [
        ['Client', p.client],
        ['Category', p.category],
        ['What we did', (p.services ?? []).join(', ')],
        ['Technologies', p.technologies.join(', ')],
    ].filter(([, value]) => value);

    return (
        <>
            <Head title={p.title} />
            <Container className="max-w-5xl py-16 lg:py-24">
                <h1 className="max-w-3xl text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.15]">
                    {p.title}
                </h1>
                <p className="mt-6 max-w-3xl text-xl leading-relaxed text-body">
                    {p.summary}
                </p>
                {p.image_url && (
                    <img
                        src={p.image_url}
                        alt={p.title}
                        className="mt-12 w-full rounded-3xl border border-[#e2e8f0]"
                    />
                )}
                <div className="mt-12 grid gap-12 lg:grid-cols-[1fr_260px]">
                    <div className="text-lg leading-relaxed break-words whitespace-pre-line">
                        {p.body}
                    </div>
                    <div>
                        <dl className="space-y-5">
                            {facts.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-sm text-body">
                                        {label}
                                    </dt>
                                    <dd className="mt-1 font-medium">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {p.url && (
                            <a
                                href={p.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="mt-6 inline-flex items-center gap-2 font-semibold text-cyan-brand hover:text-brand"
                            >
                                <Icon name="Globe" /> Visit the project
                            </a>
                        )}
                    </div>
                </div>
                <ArrowLink href="/projects" className="mt-14">
                    More projects
                </ArrowLink>
            </Container>
        </>
    );
}
