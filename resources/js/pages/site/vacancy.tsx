import { Head } from '@inertiajs/react';
import { ApplyForm } from '@/components/site/apply-form';
import type { Me, Question } from '@/components/site/apply-form';
import { ArrowLink, ButtonLink, Container } from '@/components/site/ui';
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
        questions: Question[];
    };
    sources: string[];
    me: Me | null;
};

export default function VacancyPage({ vacancy: v, sources, me }: Props) {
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
                <div id="apply" className="mt-12 scroll-mt-28 rounded-3xl border border-[#dbe7f5] bg-white p-6 sm:p-9">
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
                            <Apply {...{ vacancy: v, sources, me }} />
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

/** What the visitor can do now: make an account, confirm the address, apply, or look at what was sent. */
function Apply({ vacancy: v, sources, me }: Props) {
    if (!me) {
        return (
            <>
                <p className="mt-4 leading-relaxed text-body">You need an account to apply. There you see how far your application is, answer invitations and write to us.</p>
                <div className="mt-6 flex flex-wrap gap-3">
                    <ButtonLink href={`/applicant/register?job=${v.slug}`} size="sm">Create an account</ButtonLink>
                    <ButtonLink href={`/applicant/login?job=${v.slug}`} size="sm" variant="outline">Sign in</ButtonLink>
                </div>
            </>
        );
    }

    if (me.applied) {
        return (
            <>
                <p className="mt-4 leading-relaxed text-body">You have applied for this position.</p>
                <ButtonLink href={`/applicant/applications/${me.applied}`} size="sm" className="mt-6">See my application</ButtonLink>
            </>
        );
    }

    if (me.verify) {
        return (
            <>
                <p className="mt-4 leading-relaxed text-body">First confirm your email address. We sent a link to <strong className="font-semibold break-all text-ink">{me.email}</strong>. It brings you back to this page.</p>
                <ButtonLink href="/applicant" size="sm" variant="outline" className="mt-6">I did not get the email</ButtonLink>
            </>
        );
    }

    return <ApplyForm slug={v.slug} sources={sources} questions={v.questions} me={me} />;
}
