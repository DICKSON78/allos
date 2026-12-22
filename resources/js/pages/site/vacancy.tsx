import { Head } from '@inertiajs/react';
import { ApplyForm } from '@/components/site/apply-form';
import { ArrowLink, Container } from '@/components/site/ui';
import { formatDate } from '@/lib/format';
import { label } from '@/lib/i18n';

type Props = {
    vacancy: {
        title: string;
        slug: string;
        department: string | null;
        location: string;
        type: string;
        summary: string | null;
        body: string;
        closes_on: string | null;
        open: boolean;
    };
    sources: string[];
};

export default function VacancyPage({ vacancy: v, sources }: Props) {
    return (
        <>
            <Head title={v.title} />
            <Container className="max-w-3xl py-16 lg:py-24">
                <h1 className="text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.15]">
                    {v.title}
                </h1>
                <p className="mt-5 text-body">
                    {[v.location, label(v.type), v.department]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                {v.summary && (
                    <p className="mt-6 text-xl leading-relaxed text-body">
                        {v.summary}
                    </p>
                )}
                <div className="mt-10 text-lg leading-relaxed break-words whitespace-pre-line">
                    {v.body}
                </div>
                <div className="mt-12 rounded-3xl bg-ice p-7 sm:p-9">
                    {v.open ? (
                        <>
                            <h2 className="text-xl font-semibold">
                                Apply for this position
                            </h2>
                            {v.closes_on && (
                                <p className="mt-2 text-body">
                                    Apply by {formatDate(v.closes_on)}.
                                </p>
                            )}
                            <ApplyForm slug={v.slug} sources={sources} />
                        </>
                    ) : (
                        <p className="font-medium">
                            Applications for this position are closed.
                        </p>
                    )}
                </div>
                <ArrowLink href="/careers" className="mt-12">
                    All open positions
                </ArrowLink>
            </Container>
        </>
    );
}
