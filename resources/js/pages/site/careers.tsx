import { Head, Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { PageHero } from '@/components/site/page-parts';
import { Container } from '@/components/site/ui';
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
