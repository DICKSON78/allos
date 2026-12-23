import { Donut } from '@/components/donut';
import { Icon } from '@/components/icon';
import { Head } from '@inertiajs/react';
import { DataFlow } from '@/components/site/data-flow';
import { FilmBand } from '@/components/site/film';
import { HeroConsole } from '@/components/site/hero-console';
import {
    ArrowLink,
    ButtonLink,
    Container,
    Eyebrow,
    Infinity,
    Room,
} from '@/components/site/ui';
import type { IconName } from '@/components/icon';
import { IndustryExplorer } from '@/components/site/industry-explorer';
import { ProcessLoop } from '@/components/site/process-loop';
import { Drift } from '@/components/site/drift';
import { Portal } from '@/components/site/portal';
import { ProjectRail } from '@/components/site/project-rail';
import { Words } from '@/components/site/words';
import type { ProjectSummary } from '@/components/site/project-showcase';
import { Rise } from '@/components/site/motion';
import { CallToAction } from '@/components/site/page-parts';
import { Story } from '@/components/site/stage/stage';
import { TechLayers } from '@/components/site/tech-layers';
import { principles, reasons, services } from '@/data/site';
import { cn } from '@/lib/utils';
import type { CSSProperties } from 'react';

export default function Home({ projects }: { projects: ProjectSummary[] }) {
    return (
        <>
            <Head title="Engineering Digital Solutions for a Smarter Future" />
            <Opening />
            <Walk />
            <InUse />
            <Domains />
            <WhyAllos />
            <Featured />
            <Process />
            <Projects projects={projects} />
            <Technologies />
            <CallToAction flush />
        </>
    );
}

/** The whole company in one scene: the sign, the four services, and the mountain of our country. */
function Opening() {
    const side = ['right', 'left', 'right', 'left'] as const;
    const shape = ['screen', 'data', 'shield', 'servers'] as const;

    return (
        <Story
            acts={[
                { shape: 'loop', content: <Hero /> },
                ...services.map((s, i) => ({
                    shape: shape[i],
                    side: side[i],
                    content: (
                        <>
                            <h2 className="text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.08] lg:text-6xl"><Words accent={s.title.split(' ').length > 2 ? 2 : 1}>{s.title}</Words></h2>
                            <p className="mt-5 max-w-lg text-lg leading-relaxed text-body lg:text-xl">{s.text}</p>
                            <ArrowLink href={`/services#${s.id}`} className="mt-7 text-lg">
                                Learn more<span className="sr-only"> about {s.title}</span>
                            </ArrowLink>
                        </>
                    ),
                })),
                {
                    shape: 'mountain',
                    side: 'center',
                    content: (
                        <>
                            <h2 className="text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.08] lg:text-6xl"><Words accent={2}>Technology That Moves Organizations Forward.</Words></h2>
                            <p className="mt-5 text-lg leading-relaxed text-body">
                                Allos Company Limited is a Tanzania-based technology partner. We work closely with businesses, public institutions and development organizations to understand real operational challenges, then engineer software and
                                infrastructure that is secure, scalable and built to last.
                            </p>
                            <ArrowLink href="/about" className="mt-6 text-lg">
                                Learn more about Allos
                            </ArrowLink>
                        </>
                    ),
                },
            ]}
        />
    );
}

function Hero() {
    return (
        <div className="scene-words">
            <p className="hidden items-center gap-2 rounded-full sm:inline-flex border border-[#d3e9f8] bg-white py-1.5 pr-4 pl-1.5 text-[13px] font-medium text-brand">
                <span className="rounded-full bg-brand px-2.5 py-0.5 text-[11px] font-semibold text-white">Allos</span>
                Based in Tanzania · Serving clients worldwide
            </p>
            <h1 className="mt-6 max-w-[560px] text-[2.5rem] leading-[1.02] font-bold tracking-[-0.03em] text-brand sm:text-[3.8rem]"><Words accent={2}>Engineering Digital Solutions for a Smarter Future.</Words></h1>
            <p className="mt-6 max-w-[500px] leading-relaxed text-body sm:text-lg">
                At Allos, we design and develop innovative software systems, secure digital infrastructure and intelligent technology solutions that help organizations transform operations and unlock new opportunities.
            </p>
            <div className="mt-8 flex flex-wrap gap-3">
                <ButtonLink href="/services" variant="cyan">
                    Explore Our Services <Icon name="ArrowRight" />
                </ButtonLink>
                <ButtonLink href="/contact">
                    <Icon name="ChatsCircle" /> Talk to Our Team
                </ButtonLink>
            </div>
            <ul className="mt-8 flex flex-wrap gap-x-4 gap-y-2 text-[13px] text-body">
                {['Enterprise-grade engineering', 'Secure by design', 'Long-term support'].map((x) => (
                    <li key={x} className="flex items-center gap-2">
                        <Icon name="CheckCircle" className="text-cyan-brand" /> {x}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** What we do, in words as large as the page. */
function Walk() {
    return (
        <div className="bg-ice">
            <Drift
                rows={[
                    { words: ['Software', 'Data', 'Cybersecurity', 'Infrastructure'], className: 'text-brand' },
                    { words: ['Finance', 'Health', 'Logistics', 'Procurement', 'People'], className: 'text-cyan-brand' },
                ]}
            />
        </div>
    );
}

/** What the work looks like on a screen, in layers that move apart when the mouse moves. */
function InUse() {
    return (
        <section className="relative overflow-x-clip py-20 lg:py-28">
            <Room />
            <Container className="relative grid grid-cols-[minmax(0,1fr)] items-center gap-14 lg:grid-cols-[1fr_600px] lg:gap-16">
                <div>
                    <h2 className="max-w-md text-4xl font-bold tracking-tight text-balance text-brand sm:text-5xl sm:leading-[1.1]"><Words accent={3}>Built around the people who use it</Words></h2>
                    <dl className="mt-10 space-y-7">
                        {principles.map((p) => (
                            <div key={p.title} className="flex gap-5">
                                <Icon name={p.icon} size={30} className="mt-0.5 text-cyan-brand" />
                                <div>
                                    <dt className="text-xl font-semibold">{p.title}</dt>
                                    <dd className="mt-1 leading-relaxed text-body">{p.text}</dd>
                                </div>
                            </div>
                        ))}
                    </dl>
                </div>
                <div className="h-[calc(540px*var(--s))] [--s:0.56] sm:[--s:1]">
                    <div className="w-[580px] origin-top-left scale-(--s)">
                        <Rise follow turn={-24} tilt={26}>
                            <HeroConsole />
                        </Rise>
                    </div>
                </div>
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

export function WhyAllos() {
    return (
        <Portal film="code" title="Your Success, Our Code." accent={2}>
            <Container className="relative grid gap-12 py-24 lg:min-h-lvh lg:grid-cols-[320px_1fr] lg:content-center lg:gap-26 lg:py-36">
                <div>
                    <Eyebrow>Why Allos</Eyebrow>
                    <h2 className="mt-4 text-4xl font-bold tracking-tight sm:text-[42px] sm:leading-[1.25]">
                        Why organizations choose Allos
                    </h2>
                    <p className="mt-6 text-lg leading-[1.63] text-white/80">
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
                            className="bg-navy/75 px-8 pt-9 pb-8"
                        >
                            <Icon
                                name={r.icon}
                                className="text-2xl text-cyan-brand"
                            />
                            <h3 className="mt-6 text-lg font-bold">
                                {r.title}
                            </h3>
                            <p className="mt-1.5 text-[15px] leading-relaxed text-white/75">
                                {r.text}
                            </p>
                        </div>
                    ))}
                </div>
            </Container>
        </Portal>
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
        <section className="relative overflow-x-clip py-20 lg:py-28">
            <Room />
            <Container className="relative">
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
                <Rise className="mt-14">
                <div className="grid gap-5 lg:grid-cols-[1.415fr_1fr]">
                    <article className="flex flex-col items-start rounded-[1.75rem] border border-[#d3e9f8] bg-ice p-6 sm:p-9">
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
                            className="mt-8 flex w-full flex-1 flex-col rounded-2xl bg-white pb-6 shadow-[0_24px_40px_-16px_#0b114726]"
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
                                {modules.map(([icon, label, bar], i) => (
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
                                                    'filling h-full rounded-full',
                                                    bar,
                                                )}
                                                style={{ animationDelay: `${i * 0.35}s` }}
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                            {/* From every department into one ring */}
                            <svg viewBox="0 0 600 44" preserveAspectRatio="none" fill="none" className="-mt-5 h-11 w-full px-5 max-sm:hidden">
                                {[70, 223, 377, 530].map((x, i) => (
                                    <path key={x} d={`M${x} 0C${x} 34 72 12 72 44`} stroke={i % 2 ? '#2c3892' : '#109fe3'} strokeWidth="2" strokeDasharray="3 9" strokeLinecap="round" vectorEffect="non-scaling-stroke" className="data-flow" />
                                ))}
                            </svg>
                            <div className="flex flex-1 items-center gap-5 px-5 sm:gap-3">
                                <Donut
                                    parts={[
                                        { name: 'Finance', value: 40, color: '#109fe3' },
                                        { name: 'HR', value: 34, color: '#2c3892' },
                                        { name: 'Assets', value: 26, color: '#8fd0f2' },
                                    ]}
                                    thickness={16}
                                    className="w-24 shrink-0 sm:w-36 [&>svg]:animate-[turning_16s_linear_infinite]"
                                >
                                    <Icon name="Wallet" size={28} className="text-brand" />
                                </Donut>
                                <svg viewBox="0 0 48 132" fill="none" className="w-12 shrink-0 max-sm:hidden">
                                    {[18, 66, 114].map((y, i) => (
                                        <path key={y} d={`M2 66C26 66 22 ${y} 46 ${y}`} stroke={i === 1 ? '#2c3892' : '#109fe3'} strokeWidth="2" strokeDasharray="3 9" strokeLinecap="round" className="data-flow" />
                                    ))}
                                </svg>
                                <div className="min-w-0 flex-1 space-y-2 text-xs">
                                    {[
                                        ['Payroll workflow', 'Approved', 'In review'],
                                        ['Purchase request', 'In review', 'Received'],
                                        ['Asset handover', 'Approved', 'In review'],
                                    ].map(([a, b, before], i) => (
                                        <p
                                            key={a}
                                            className="handled flex items-center gap-2 rounded-lg bg-mist px-4 py-2.5"
                                            style={{ '--late': `${1.6 + i * 1.1}s` } as CSSProperties}
                                        >
                                            <span
                                                className={cn(
                                                    'size-2 rounded-full',
                                                    i === 1
                                                        ? 'bg-brand'
                                                        : 'bg-cyan-brand',
                                                )}
                                            />
                                            <span className="font-medium">{a}</span>
                                            <span className="ml-auto grid justify-items-end whitespace-nowrap">
                                                <span className="handled-before col-start-1 row-start-1 text-[#64748b]">{before}</span>
                                                <span className="handled-after col-start-1 row-start-1 font-semibold text-brand">{b}</span>
                                            </span>
                                        </p>
                                    ))}
                                </div>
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
                            <DataFlow />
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
                                        className="data-flow [--dash:-10]"
                                    />
                                    <circle cx="72" cy="54" r="5" fill="#fff" />
                                    <circle cx="326" cy="22" r="5" fill="#fff" />
                                    <circle cx="72" cy="54" r="5" stroke="#fff" className="arriving" />
                                    <circle cx="326" cy="22" r="5" stroke="#fff" className="arriving [animation-delay:3.6s]" />
                                    {/* The parcel on its way from the warehouse to its destination */}
                                    <g className="parcel">
                                        <circle r="12" fill="#109fe3" stroke="#fff" strokeWidth="2" />
                                        <path d="M-5-2.5 0-5l5 2.5v5L0 5l-5-2.5ZM-5-2.5 0 0l5-2.5M0 0v5" stroke="#fff" strokeWidth="1.3" strokeLinejoin="round" />
                                    </g>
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
                </Rise>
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
    eyebrow?: string;
    title: string;
    text?: string;
    light?: boolean;
}) {
    return (
        <div className="max-w-2xl">
            {eyebrow && <Eyebrow>{eyebrow}</Eyebrow>}
            <h2
                className={cn(
                    'font-bold tracking-tight text-balance',
                    light ? 'text-4xl text-brand sm:text-6xl sm:leading-[1.05]' : 'mt-4 text-4xl text-brand sm:text-[42px] sm:leading-[1.2]',
                )}
            >
                <Words accent={3}>{title}</Words>
            </h2>
            {text && (
                <p
                    className={cn(
                        'mt-5 text-lg leading-relaxed text-body',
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
        <section className="relative py-20 lg:py-28">
            <Room />
            <Container className="relative">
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
        <>
            <FilmBand name="city" className="pt-20 lg:pt-28">
                <Container className="py-20 lg:py-28">
                    <SectionHeading light title="One continuous loop, from first talk to daily use" text="Launch is not the end. What we learn from daily use becomes the start of the next improvement." />
                </Container>
            </FilmBand>
            <section className="overflow-x-clip bg-mist py-16 lg:py-24">
                <Container>
                    <ProcessLoop />
                </Container>
            </section>
        </>
    );
}

/** Appears as soon as the office publishes a project. */
function Projects({ projects }: { projects: ProjectSummary[] }) {
    if (projects.length === 0) {
        return null;
    }

    return <ProjectRail projects={projects} />;
}

function Technologies() {
    return (
        <section className="relative overflow-x-clip py-20 lg:py-32">
            <Room />
            <Container className="relative grid gap-12 lg:grid-cols-[1fr_1.7fr] lg:gap-16">
                <div className="lg:sticky lg:top-32 lg:self-start">
                    <SectionHeading eyebrow="Technologies" title="Every layer, built with tools that last" text="From the screen your team touches to the servers underneath, we use established technology with long-term support." />
                </div>
                <Rise turn={-14}>
                    <TechLayers />
                </Rise>
            </Container>
        </section>
    );
}
