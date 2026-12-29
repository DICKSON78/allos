import { Head, Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { PageHero } from '@/components/site/page-parts';
import { ButtonLink, Container } from '@/components/site/ui';
import { useCompany } from '@/hooks/use-company';
import { formatDate } from '@/lib/format';
import { label } from '@/lib/i18n';

type Vacancy = {
    id: number;
    title: string;
    slug: string;
    department: string | null;
    location: string;
    type: string;
    summary: string | null;
    closes_on: string | null;
};

export default function Careers({ vacancies }: { vacancies: Vacancy[] }) {
    const company = useCompany();
    const me = usePage().props.applicant;

    return (
        <>
            <Head title="Careers" />
            <PageHero
                shape="stairs"
                short
                title="Build useful software with us"
                text="Our open positions are listed here. Every advert explains the work and how to apply."
            />
            <Container className="space-y-4 pt-16 pb-24">
                <div className="mb-8 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-ice px-7 py-5">
                    <p className="flex min-w-0 flex-1 basis-64 items-center gap-3 leading-relaxed">
                        <Icon name="UserCircle" size={28} className="shrink-0 text-cyan-brand" />
                        {me ? `You are signed in as ${me.name}.` : 'Have you applied already? Follow your application in the applicant portal.'}
                    </p>
                    <span className="flex flex-wrap gap-2.5">
                        <ButtonLink href="/applicant" size="sm">{me ? 'My applications' : 'Sign in'}</ButtonLink>
                        {!me && <ButtonLink href="/applicant/register" size="sm" variant="outline">Create an account</ButtonLink>}
                    </span>
                </div>
                {vacancies.length === 0 && (
                    <div className="rounded-3xl border border-[#e2e8f0] bg-mist p-8 sm:p-12">
                        <h2 className="text-2xl font-semibold">
                            No open positions right now
                        </h2>
                        <p className="mt-3 max-w-xl leading-relaxed text-body">
                            New adverts appear on this page. For questions about
                            working at Allos, write to{' '}
                            <a
                                href={`mailto:${company.email}`}
                                className="font-medium text-brand underline"
                            >
                                {company.email}
                            </a>
                            .
                        </p>
                    </div>
                )}
                {vacancies.map((v) => (
                    <Link
                        key={v.id}
                        href={`/careers/${v.slug}`}
                        className="group flex flex-wrap items-center gap-x-8 gap-y-4 rounded-3xl border border-[#e2e8f0] p-7 transition hover:border-cyan-brand"
                    >
                        <span className="min-w-0 flex-1 basis-72">
                            <span className="block text-xl font-semibold group-hover:text-brand">
                                {v.title}
                            </span>
                            {v.summary && (
                                <span className="mt-2 block leading-relaxed text-body">
                                    {v.summary}
                                </span>
                            )}
                            <span className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm text-body">
                                <span className="inline-flex items-center gap-1.5">
                                    <Icon name="MapPin" /> {v.location}
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Icon name="Briefcase" /> {label(v.type)}
                                </span>
                                {v.department && (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Icon name="UsersThree" />{' '}
                                        {v.department}
                                    </span>
                                )}
                                {v.closes_on && (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Icon name="CalendarBlank" /> Apply by{' '}
                                        {formatDate(v.closes_on)}
                                    </span>
                                )}
                            </span>
                        </span>
                        <Icon
                            name="ArrowRight"
                            className="text-xl text-cyan-brand"
                        />
                    </Link>
                ))}
            </Container>
        </>
    );
}
