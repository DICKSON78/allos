import { Head, Link, usePage } from '@inertiajs/react';
import { InterviewCard, OfferCard } from '@/components/applicant/application';
import type { Interview, Offer, Summary } from '@/components/applicant/application';
import { Card, Pill, buttonClass } from '@/components/applicant/ui';
import { Icon } from '@/components/icon';
import { formatDate } from '@/lib/format';
import { label } from '@/lib/i18n';

type Job = { id: number; title: string; slug: string; location: string; type: string; closes_on: string | null };
type Props = { applications: Summary[]; interviews: (Interview & { application_id: number; job: string })[]; offers: Offer[]; complete: number; missing: string[]; jobs: Job[] };

const parts: Record<string, string> = { headline: 'a headline', about: 'a few words about you', city: 'your city', skills: 'your skills', experience: 'your experience', education: 'your education', languages: 'your languages', cv: 'your CV' };

export default function Home({ applications, interviews, offers, complete, missing, jobs }: Props) {
    const name = usePage().props.applicant!.name.split(' ')[0];

    return (
        <>
            <Head title="My applications" />
            <h1 className="text-4xl font-bold tracking-tight text-brand">Welcome, {name}</h1>
            <div className="mt-8 grid gap-6">
                {offers.map((o) => <OfferCard key={o.url} offer={o} />)}
                {interviews.map((i) => <InterviewCard key={i.id} interview={i} application={i.application_id} job={i.job} />)}
                {complete < 100 && (
                    <Card>
                        <div className="flex flex-wrap items-center justify-between gap-5">
                            <div className="min-w-0 flex-1 basis-72">
                                <h2 className="text-lg font-semibold">Your profile is {complete}% complete</h2>
                                <div className="mt-3 h-2 rounded-full bg-ice"><div className="h-2 rounded-full bg-cyan-brand" style={{ width: `${complete}%` }} /></div>
                                <p className="mt-3 text-body">Still missing: {missing.map((m) => parts[m]).join(', ')}.</p>
                            </div>
                            <Link href="/applicant/profile" className={buttonClass('outline', true)}>Complete it</Link>
                        </div>
                    </Card>
                )}
                <Card title="My applications" icon="Briefcase">
                    {applications.length === 0 && <p className="text-body">You have not applied for a job yet.</p>}
                    <ul className="divide-y divide-[#e2e8f0]">
                        {applications.map((a) => (
                            <li key={a.id}>
                                <Link href={`/applicant/applications/${a.id}`} className="group flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-4">
                                    <span className="min-w-0">
                                        <span className="block text-lg font-semibold group-hover:text-brand">{a.job.title}</span>
                                        <span className="mt-0.5 block text-sm text-body">{a.job.location} · Applied {formatDate(a.applied_at)}</span>
                                    </span>
                                    <span className="flex items-center gap-3">
                                        {a.unread > 0 && <span className="flex items-center gap-1.5 text-sm font-medium text-cyan-brand"><Icon name="ChatCircleText" size={18} /> {a.unread} new</span>}
                                        <Pill value={a.status} />
                                        <Icon name="ArrowRight" className="text-cyan-brand max-sm:hidden" />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
                <Card title="Open positions" icon="MagnifyingGlass">
                    {jobs.length === 0 && <p className="text-body">There are no other open positions right now.</p>}
                    <ul className="divide-y divide-[#e2e8f0]">
                        {jobs.map((j) => (
                            <li key={j.id}>
                                <Link href={`/careers/${j.slug}`} className="group flex items-center justify-between gap-4 py-4">
                                    <span className="min-w-0">
                                        <span className="block text-lg font-semibold group-hover:text-brand">{j.title}</span>
                                        <span className="mt-0.5 block text-sm text-body">{[j.location, label(j.type), j.closes_on && `Apply by ${formatDate(j.closes_on)}`].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    <Icon name="ArrowRight" className="shrink-0 text-cyan-brand" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </>
    );
}
