import { Icon } from '@/components/icon';
import { Head } from '@inertiajs/react';
import { HeroConsole } from '@/components/site/hero-console';
import {
    ArrowLink,
    ButtonLink,
    CallToAction,
    Container,
    Eyebrow,
    Infinity,
} from '@/components/site/ui';
import type { IconName } from '@/components/icon';
import { IndustryExplorer } from '@/components/site/industry-explorer';
import { ProcessLoop } from '@/components/site/process-loop';
import { ProjectShowcase } from '@/components/site/project-showcase';
import type { ProjectSummary } from '@/components/site/project-showcase';
import { TechLayers } from '@/components/site/tech-layers';
import { principles, reasons, services } from '@/data/site';
import { cn } from '@/lib/utils';

export default function Home({ projects }: { projects: ProjectSummary[] }) {
    return (
        <>
            <Head title="Engineering Digital Solutions for a Smarter Future" />
            <Hero />
            <WhoWeAre />
            <Services />
            <Domains />
            <WhyAllos />
            <Featured />
            <Process />
            <Projects projects={projects} />
            <Technologies />
            <CallToAction />
        </>
    );
}

function Hero() {
    return (
        <section className="relative overflow-hidden bg-[radial-gradient(60%_70%_at_100%_10%,#cfeafb,transparent),linear-gradient(#f2f8ff,#fff)]">
            <div className="absolute inset-0 bg-grid mask-b-from-30%" />
            <Infinity
                className="absolute -left-28 bottom-16 w-[500px] text-brand/[0.07]"
                width={3.5}
            />
            <Container className="relative flex flex-col gap-16 py-16 lg:py-24 xl:min-h-[800px] xl:flex-row xl:items-start xl:justify-between xl:pt-[122px] xl:pb-0">
                <div className="max-w-[580px]">
                    <p className="inline-flex items-center gap-2 rounded-full border border-[#d3e9f8] bg-white py-1.5 pr-4 pl-1.5 text-[13px] font-medium text-brand shadow-sm">
                        <span className="rounded-full bg-brand px-2.5 py-0.5 text-[11px] font-semibold text-white">
                            Allos
                        </span>
                        Based in Tanzania · Serving clients worldwide
                    </p>
                    <h1 className="mt-8 text-[2.75rem] leading-[1.02] font-bold tracking-[-0.03em] text-brand sm:text-[61px] sm:leading-[60px]">
                        Engineering Digital Solutions for a{' '}
                        <span className="text-cyan-brand">
                            Smarter Future.
                        </span>
                    </h1>
                    <p className="mt-6 max-w-[550px] text-lg leading-[1.63] text-body">
                        At Allos, we design and develop innovative software
                        systems, secure digital infrastructure and intelligent
                        technology solutions that help organizations transform
                        operations and unlock new opportunities.
                    </p>
                    <div className="mt-9 flex flex-wrap gap-3">
                        <ButtonLink href="/services" variant="cyan">
                            Explore Our Services <Icon name="ArrowRight" />
                        </ButtonLink>
                        <ButtonLink href="/contact" variant="outline">
                            <Icon name="ChatsCircle" /> Talk to Our Team
                        </ButtonLink>
                    </div>
                    <ul className="mt-10 flex flex-wrap gap-x-4 gap-y-3 text-[13px] text-body">
                        {[
                            'Enterprise-grade engineering',
                            'Secure by design',
                            'Long-term support',
                        ].map((t) => (
                            <li key={t} className="flex items-center gap-2">
                                <Icon
                                    name="CheckCircle"
                                    className="text-cyan-brand"
                                />
                                {t}
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="h-[calc(540px*var(--s))] [--s:0.58] sm:[--s:1] xl:h-auto">
                    <div className="origin-top-left scale-(--s) xl:scale-100">
                        <HeroConsole />
                    </div>
                </div>
            </Container>
        </section>
    );
}

function WhoWeAre() {
    return (
        <section className="bg-white py-20 lg:py-28">
            <Container>
                <div className="grid gap-8 lg:grid-cols-[1fr_1.32fr] lg:gap-0">
                    <div>
                        <Eyebrow>Who we are</Eyebrow>
                        <h2 className="mt-5 max-w-[450px] text-4xl font-bold tracking-tight text-brand sm:text-[42px] sm:leading-[1.25]">
                            Technology That Moves Organizations Forward.
                        </h2>
                    </div>
                    <div className="lg:-mt-1">
                        <p className="text-lg leading-[1.63] text-body">
                            Allos Company Limited is a Tanzania-based technology
                            partner focused on developing reliable digital
                            solutions for modern organizations. We work closely
                            with businesses, public institutions and development
                            organizations to understand real operational
                            challenges — then engineer software and
                            infrastructure that is secure, scalable and built to
                            last.
                        </p>
                        <ArrowLink href="/about" className="mt-6">
                            Learn more about Allos
                        </ArrowLink>
                    </div>
                </div>
                <Principles className="mt-16" />
            </Container>
        </section>
    );
}

export function Principles({ className }: { className?: string }) {
    return (
        <div className={cn('grid gap-5 md:grid-cols-3', className)}>
            {principles.map((p) => (
                <div
                    key={p.title}
                    className="rounded-3xl border border-[#e2e8f0] bg-[#f7faff] p-7"
                >
                    <span className="grid size-12 place-items-center rounded-xl border border-[#eef2f8] bg-white text-lg text-cyan-brand shadow-sm">
                        <Icon name={p.icon} />
                    </span>
                    <h3 className="mt-5 text-lg font-bold">{p.title}</h3>
                    <p className="mt-1.5 text-[15px] leading-relaxed text-body">
                        {p.text}
                    </p>
                </div>
            ))}
        </div>
    );
}

function Services() {
    return (
        <section className="bg-mist py-20 lg:py-28">
            <Container>
                <Eyebrow>What we do</Eyebrow>
                <div className="mt-4 flex flex-wrap items-end justify-between gap-6">
                    <div className="max-w-[640px]">
                        <h2 className="text-4xl font-bold tracking-tight text-brand sm:text-[42px]">
                            Core technology services
                        </h2>
                        <p className="mt-4 text-lg text-body">
                            End-to-end capabilities to design, build, secure and
                            run the systems your organization depends on.
                        </p>
                    </div>
                    <ButtonLink
                        href="/services"
                        variant="outline"
                        size="sm"
                        className="text-base"
                    >
                        View all services <Icon name="ArrowRight" />
                    </ButtonLink>
                </div>
                <div className="mt-14 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                    {services.map((s, i) => (
                        <div
                            key={s.id}
                            className="rounded-2xl border border-[#e9eef5] bg-white p-7 shadow-sm transition hover:-translate-y-1 hover:shadow-lg"
                        >
                            <span className="grid size-14 place-items-center rounded-2xl bg-ice text-xl text-cyan-brand">
                                <Icon name={s.icon} />
                            </span>
                            <p className="mt-6 text-xs font-medium text-[#94a3b8]">
                                0{i + 1}
                            </p>
                            <h3 className="mt-1 text-xl leading-7 font-bold">
                                {s.title}
                            </h3>
                            <p className="mt-3 text-[15px] leading-relaxed text-body">
                                {s.text}
                            </p>
                            <ArrowLink
                                href={`/services#${s.id}`}
                                className="mt-5 text-sm"
                            >
                                Learn more
                                <span className="sr-only"> about {s.title}</span>
                            </ArrowLink>
                        </div>
                    ))}
                </div>
            </Container>
        </section>
    );
}

export function WhyAllos() {
    return (
        <section className="relative overflow-hidden bg-navy py-20 text-white lg:py-28">
            <div className="absolute inset-0 bg-[radial-gradient(40%_60%_at_82%_10%,#109fe34d,transparent)]" />
            <div className="absolute inset-0 bg-grid [--grid:#ffffff08]" />
            <Container className="relative grid gap-12 lg:grid-cols-[320px_1fr] lg:gap-26">
                <div>
                    <Eyebrow>Why Allos</Eyebrow>
                    <h2 className="mt-4 text-4xl font-bold tracking-tight sm:text-[42px] sm:leading-[1.25]">
                        Why organizations choose Allos
                    </h2>
                    <p className="mt-6 text-lg leading-[1.63] text-white/65">
                        We combine technical depth with a genuine understanding
                        of how organizations operate — delivering systems that
                        work today and scale tomorrow.
                    </p>
                    <p className="mt-10 inline-flex items-center gap-4 rounded-2xl border border-white/15 bg-white/5 px-5 py-4 text-base whitespace-nowrap font-bold">
                        <Infinity
                            className="w-10 text-cyan-brand"
                            width={18}
                        />
                        Your Success, Our Code.
                    </p>
                </div>
                <div className="grid gap-px overflow-hidden rounded-[1.75rem] border border-white/15 bg-white/15 sm:grid-cols-2">
                    {reasons.map((r) => (
                        <div
                            key={r.title}
                            className="bg-navy/95 px-8 pt-9 pb-8"
                        >
                            <Icon
                                name={r.icon}
                                className="text-2xl text-cyan-brand"
                            />
                            <h3 className="mt-6 text-lg font-bold">
                                {r.title}
                            </h3>
                            <p className="mt-1.5 text-[15px] leading-relaxed text-white/60">
                                {r.text}
                            </p>
                        </div>
                    ))}
                </div>
            </Container>
        </section>
    );
}

function Badge({
    children,
    className,
}: {
    children: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-block rounded-full border border-[#dbe4f3] bg-white px-3 py-1 text-xs font-semibold text-brand',
                className,
            )}
        >
            {children}
        </span>
    );
}

const modules: [IconName, string, string][] = [
    ['Wallet', 'Finance', 'w-3/4 bg-cyan-brand'],
    ['Users', 'Human Resources', 'w-2/3 bg-brand'],
    ['ShoppingCart', 'Procurement', 'w-1/2 bg-cyan-brand'],
    ['Archive', 'Assets', 'w-5/6 bg-brand'],
];

function Featured() {
    return (
        <section className="bg-white pt-20 lg:pt-28">
            <Container>
                <div className="mx-auto max-w-[700px] text-center">
                    <Eyebrow>Featured solutions</Eyebrow>
                    <h2 className="mt-4 text-4xl font-bold tracking-tight text-brand sm:text-[42px] sm:leading-[1.25]">
                        Intelligent systems, engineered{' '}
                        <br className="max-lg:hidden" />
                        for real operations
                    </h2>
                    <p className="mt-5 text-lg text-body">
                        A selection of the technology solutions Allos designs,
                        develops and supports.
                    </p>
                </div>
                <div className="mt-14 grid gap-5 lg:grid-cols-[1.415fr_1fr]">
                    <article className="rounded-[1.75rem] border border-[#d3e9f8] bg-ice p-6 sm:p-9">
                        <Badge>Enterprise</Badge>
                        <h3 className="mt-4 text-2xl font-bold">
                            Enterprise Management Systems
                        </h3>
                        <p className="mt-2 max-w-[510px] leading-normal text-body">
                            Unified platforms connecting finance, HR,
                            procurement and assets in one secure, centralized
                            system.
                        </p>
                        <div
                            aria-hidden="true"
                            className="mt-8 rounded-2xl bg-white pb-12 shadow-[0_24px_40px_-16px_#0b114726]"
                        >
                            <div className="flex items-center gap-1.5 border-b border-[#eef2f8] px-5 py-3 text-xs text-[#94a3b8]">
                                <span className="mr-auto text-sm font-semibold text-ink">
                                    Organization Overview
                                </span>
                                <span className="grid size-7 place-items-center rounded-lg bg-mist">
                                    <Icon name="MagnifyingGlass" />
                                </span>
                                <span className="grid size-7 place-items-center rounded-lg bg-mist">
                                    <Icon name="Bell" />
                                </span>
                            </div>
                            <div className="grid grid-cols-2 gap-3 p-5 sm:grid-cols-4">
                                {modules.map(([icon, label, bar]) => (
                                    <div
                                        key={label}
                                        className="rounded-xl border border-[#eef2f8] p-3.5"
                                    >
                                        <Icon
                                            name={icon}
                                            className="text-cyan-brand"
                                        />
                                        <p className="mt-3 text-xs whitespace-nowrap text-body">
                                            {label}
                                        </p>
                                        <div className="mt-2 h-1.5 rounded-full bg-ice">
                                            <div
                                                className={cn(
                                                    'h-full rounded-full',
                                                    bar,
                                                )}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <div className="space-y-2 px-5 text-xs">
                                {[
                                    ['Payroll workflow', 'Approved'],
                                    ['Purchase request', 'In review'],
                                ].map(([a, b], i) => (
                                    <p
                                        key={a}
                                        className="flex items-center gap-2 rounded-lg bg-mist px-4 py-2.5"
                                    >
                                        <span
                                            className={cn(
                                                'size-2 rounded-full',
                                                i ? 'bg-brand' : 'bg-cyan-brand',
                                            )}
                                        />
                                        <span className="font-medium">{a}</span>
                                        <span className="ml-auto text-[#94a3b8]">
                                            {b}
                                        </span>
                                    </p>
                                ))}
                            </div>
                        </div>
                        <ButtonLink
                            href="/solutions#enterprise-management"
                            size="sm"
                            className="mt-7"
                        >
                            Learn More <Icon name="ArrowRight" />
                        </ButtonLink>
                    </article>

                    <div className="grid gap-5">
                        <article className="relative rounded-[1.75rem] border border-[#e2e8f0] bg-mist p-7">
                            <CornerLink
                                href="/solutions#data-platforms"
                                label="Data Management Platforms"
                            />
                            <Badge>Data</Badge>
                            <h3 className="mt-3 text-xl font-bold">
                                Data Management Platforms
                            </h3>
                            <p className="mt-1 text-sm text-body">
                                Centralize, govern and visualize organizational
                                data.
                            </p>
                            <div
                                aria-hidden="true"
                                className="mt-6 flex h-32 items-end gap-2 rounded-2xl bg-white px-4 pt-5 pb-4"
                            >
                                {[42, 64, 48, 80, 56, 100, 72, 50].map(
                                    (h, i) => (
                                        <span
                                            key={i}
                                            style={{ height: `${h}%` }}
                                            className={cn(
                                                'flex-1 rounded-t-md',
                                                i === 5
                                                    ? 'bg-brand'
                                                    : i % 2
                                                      ? 'bg-cyan-brand/50'
                                                      : i === 6
                                                        ? 'bg-cyan-brand/50'
                                                        : 'bg-ice',
                                            )}
                                        />
                                    ),
                                )}
                            </div>
                        </article>
                        <article className="relative overflow-hidden rounded-[1.75rem] bg-brand p-7 text-white">
                            <CornerLink
                                href="/solutions#logistics"
                                label="Logistics & Supply Chain Systems"
                            />
                            <Badge className="border-transparent bg-white/15 text-white">
                                Operations
                            </Badge>
                            <h3 className="mt-3 text-xl font-bold">
                                Logistics & Supply Chain Systems
                            </h3>
                            <p className="mt-1 text-sm text-white/80">
                                Track inventory, distribution and deliveries end
                                to end.
                            </p>
                            <div
                                aria-hidden="true"
                                className="mt-6 rounded-2xl border border-white/20 bg-white/10 px-4 pt-3 pb-4"
                            >
                                <svg
                                    viewBox="0 0 400 70"
                                    fill="none"
                                    className="w-full"
                                >
                                    <path
                                        d="M72 54c50-40 80 0 126-24s70-20 128-8"
                                        stroke="#fff"
                                        strokeOpacity=".6"
                                        strokeWidth="2"
                                        strokeDasharray="5 5"
                                    />
                                    <circle cx="72" cy="54" r="5" fill="#fff" />
                                    <circle
                                        cx="198"
                                        cy="30"
                                        r="6"
                                        fill="#109fe3"
                                        stroke="#fff"
                                        strokeWidth="2"
                                    />
                                    <circle cx="326" cy="22" r="5" fill="#fff" />
                                </svg>
                                <p className="mt-1 flex justify-between text-[11px] text-white/85">
                                    <span>Warehouse</span>
                                    <span>In transit</span>
                                    <span>Destination</span>
                                </p>
                            </div>
                        </article>
                    </div>
                </div>
            </Container>
        </section>
    );
}

function CornerLink({ href, label }: { href: string; label: string }) {
    return (
        <a
            href={href}
            aria-label={label}
            className="absolute top-7 right-7 grid size-11 place-items-center rounded-full border border-[#dbe4f3] bg-white text-brand transition hover:bg-ice"
        >
            <Icon name="ArrowRight" className="-rotate-45" />
        </a>
    );
}

function SectionHeading({
    eyebrow,
    title,
    text,
    light,
}: {
    eyebrow: string;
    title: string;
    text?: string;
    light?: boolean;
}) {
    return (
        <div className="max-w-2xl">
            <Eyebrow>{eyebrow}</Eyebrow>
            <h2
                className={cn(
                    'mt-4 text-4xl font-bold tracking-tight text-balance sm:text-[42px] sm:leading-[1.2]',
                    !light && 'text-brand',
                )}
            >
                {title}
            </h2>
            {text && (
                <p
                    className={cn(
                        'mt-5 text-lg leading-relaxed',
                        light ? 'text-white/70' : 'text-body',
                    )}
                >
                    {text}
                </p>
            )}
        </div>
    );
}

function Domains() {
    return (
        <section className="bg-white py-20 lg:py-28">
            <Container>
                <SectionHeading
                    eyebrow="Industries"
                    title="Technology that fits the work you do"
                />
                <div className="mt-12">
                    <IndustryExplorer />
                </div>
            </Container>
        </section>
    );
}

function Process() {
    return (
        <section className="mt-20 bg-mist py-20 lg:mt-28 lg:py-28">
            <Container>
                <SectionHeading
                    eyebrow="How we work"
                    title="One continuous loop, from first talk to daily use"
                    text="Launch is not the end. What we learn from daily use becomes the start of the next improvement."
                />
                <div className="mt-10">
                    <ProcessLoop />
                </div>
            </Container>
        </section>
    );
}

/** Appears as soon as the office publishes a project. */
function Projects({ projects }: { projects: ProjectSummary[] }) {
    if (projects.length === 0) {
        return null;
    }

    return (
        <section className="bg-white py-20 lg:py-28">
            <Container>
                <div className="flex flex-wrap items-end justify-between gap-6">
                    <SectionHeading
                        eyebrow="Our projects"
                        title="Systems we have built"
                    />
                    <ButtonLink href="/projects" variant="outline" size="sm">
                        View all projects <Icon name="ArrowRight" />
                    </ButtonLink>
                </div>
                <div className="mt-14">
                    <ProjectShowcase projects={projects} />
                </div>
            </Container>
        </section>
    );
}

function Technologies() {
    return (
        <section className="relative bg-navy py-20 text-white lg:py-28">
            <div className="absolute inset-0 bg-grid [--grid:#ffffff08]" />
            <Container className="relative grid gap-12 lg:grid-cols-[1fr_1.7fr] lg:gap-16">
                <div className="lg:sticky lg:top-32 lg:self-start">
                    <SectionHeading
                        light
                        eyebrow="Technologies"
                        title="Every layer, built with tools that last"
                        text="From the screen your team touches to the servers underneath, we use established technology with long-term support."
                    />
                </div>
                <TechLayers dark />
            </Container>
        </section>
    );
}
