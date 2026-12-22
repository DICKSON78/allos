import { Head } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { ArrowLink, ButtonLink, Container } from '@/components/site/ui';
import { company } from '@/data/site';
import { formatDate } from '@/lib/format';
import { label } from '@/lib/i18n';

type Props = {
    vacancy: {
        title: string;
        department: string | null;
        location: string;
        type: string;
        summary: string | null;
        body: string;
        closes_on: string | null;
        open: boolean;
    };
};

export default function VacancyPage({ vacancy: v }: Props) {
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
                                How to apply
                            </h2>
                            <p className="mt-2 leading-relaxed text-body">
                                Send your CV to {company.email} with the job
                                title in the subject
                                {v.closes_on &&
                                    `, by ${formatDate(v.closes_on)}`}
                                .
                            </p>
                            <ButtonLink
                                href={`mailto:${company.email}?subject=${encodeURIComponent(`Application: ${v.title}`)}`}
                                className="mt-6"
                            >
                                <Icon name="EnvelopeSimple" /> Apply by email
                            </ButtonLink>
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
