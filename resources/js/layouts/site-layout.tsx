import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Link, usePage } from '@inertiajs/react';
import { useLayoutEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { ButtonLink, Container, Infinity } from '@/components/site/ui';
import { industries, services, solutions } from '@/data/site';
import { useCompany } from '@/hooks/use-company';
import { useEntrances } from '@/hooks/use-entrances';
import { useSmoothScroll } from '@/hooks/use-smooth-scroll';
import { onScroll } from '@/lib/on-scroll';
import { cn } from '@/lib/utils';

type NavItem = {
    label: string;
    href: string;
    items?: { id: string; title: string; icon: IconName }[];
};

const nav: NavItem[] = [
    { label: 'Home', href: '/' },
    { label: 'About Us', href: '/about' },
    { label: 'Services', href: '/services', items: services },
    { label: 'Solutions', href: '/solutions', items: solutions },
    { label: 'Industries', href: '/industries', items: industries },
    { label: 'Projects', href: '/projects' },
    { label: 'Technologies', href: '/technologies' },
    { label: 'Careers', href: '/careers' },
    { label: 'Insights', href: '/insights' },
    { label: 'Contact Us', href: '/contact' },
];

const footerServices = [
    ['Software Development', '/services#software-development'],
    ['Data Management', '/services#data-management'],
    ['Cybersecurity', '/services#cybersecurity'],
    ['Logistics Systems', '/solutions#logistics'],
    ['Surveillance Systems', '/solutions#surveillance'],
    ['System Support', '/services#digital-infrastructure'],
];

export default function SiteLayout({ children }: { children: ReactNode }) {
    const path = usePage().url.split(/[?#]/)[0];
    const company = useCompany();
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);

    const [dark, setDark] = useState(false);

    useSmoothScroll();
    useEntrances(path);

    // Over a 3D scene the header has no plate of its own, only white words.
    useLayoutEffect(() => {
        const update = () => {
            const moved = window.scrollY > 8;
            const over = [...document.querySelectorAll('[data-dark]')].some((el) => {
                const r = el.getBoundingClientRect();

                return r.top <= 40 && r.bottom > 40;
            });

            return () => {
                setScrolled(moved);
                setDark(over);
            };
        };

        return onScroll(update);
    }, [path]);

    // The menu of the phone needs a plate to stand on.
    const clear = dark && !open;

    const isActive = (href: string) =>
        href === '/' ? path === '/' : path.startsWith(href) || (href === '/careers' && path.startsWith('/applicant'));

    return (
        <div className="flex min-h-screen flex-col bg-white text-ink">
            <a
                href="#main"
                className="sr-only z-50 rounded bg-white p-3 focus:not-sr-only focus:absolute"
            >
                Skip to content
            </a>
            <header
                className={cn(
                    'site-header sticky top-0 z-40 border-b transition-colors duration-300',
                    clear
                        ? cn('border-transparent text-white', scrolled && 'bg-navy/55 backdrop-blur-lg')
                        : scrolled
                        ? 'border-white/50 bg-white/70 shadow-[0_8px_30px_#0b11470f] backdrop-blur-xl backdrop-saturate-150'
                        : 'border-[#e4eaf4] bg-white',
                )}
            >
                <Container className="flex h-19 items-center justify-between gap-4">
                    <Link href="/" aria-label="Allos home">
                        <img
                            src="/images/logo.png"
                            alt="Allos Co. Ltd"
                            className={cn('h-14 w-auto transition', clear && 'brightness-0 invert')}
                        />
                    </Link>
                    <nav
                        aria-label="Main"
                        className="hidden h-full items-center gap-0.5 xl:flex"
                    >
                        {nav.map((item) => (
                            <div
                                key={item.href}
                                className="group relative flex h-full items-center"
                            >
                                <Link
                                    href={item.href}
                                    aria-current={
                                        isActive(item.href) ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex items-center gap-1.5 rounded-lg px-2 py-2.5 text-[13px] font-medium whitespace-nowrap transition min-[1400px]:px-2.5 min-[1400px]:text-sm',
                                        clear ? 'text-white/80 hover:text-white' : 'text-body hover:text-brand',
                                        isActive(item.href) &&
                                            (clear ? 'bg-white/12 font-semibold text-white' : 'bg-ice font-semibold text-brand'),
                                    )}
                                >
                                    {item.label}
                                    {item.items && (
                                        <Icon
                                            name="CaretDown"
                                            weight="bold"
                                            className="text-[11px]"
                                        />
                                    )}
                                </Link>
                                {isActive(item.href) && (
                                    <span className="absolute bottom-0 left-1/2 h-[3px] w-6 -translate-x-1/2 rounded-full bg-cyan-brand" />
                                )}
                                {item.items && (
                                    <div className="invisible absolute top-full left-0 w-80 rounded-2xl border border-[#e4eaf4] bg-white p-2 opacity-0 shadow-xl transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                                        {item.items.map((sub) => (
                                            <Link
                                                key={sub.id}
                                                href={`${item.href}#${sub.id}`}
                                                className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-body hover:bg-ice hover:text-brand"
                                            >
                                                <span className="grid size-8 place-items-center rounded-lg bg-ice text-cyan-brand">
                                                    <Icon name={sub.icon} />
                                                </span>
                                                {sub.title}
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                    </nav>
                    <div className="flex items-center gap-3">
                        <ButtonLink
                            href="/contact"
                            size="sm"
                            variant={clear ? 'white' : 'primary'}
                            className="hidden sm:inline-flex"
                        >
                            Get in Touch <Icon name="ArrowRight" />
                        </ButtonLink>
                        <button
                            type="button"
                            onClick={() => setOpen(!open)}
                            aria-expanded={open}
                            aria-controls="mobile-nav"
                            aria-label={open ? 'Close menu' : 'Open menu'}
                            className={cn('grid size-11 place-items-center rounded-lg text-xl xl:hidden', clear ? 'text-white hover:bg-white/10' : 'text-brand hover:bg-ice')}
                        >
                            <Icon name={open ? 'X' : 'List'} />
                        </button>
                    </div>
                </Container>
                {open && (
                    <nav
                        id="mobile-nav"
                        aria-label="Mobile"
                        className="border-t border-[#e4eaf4] bg-white px-5 py-4 xl:hidden"
                    >
                        {nav.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                onClick={() => setOpen(false)}
                                className={cn(
                                    'block rounded-lg px-4 py-3 font-medium text-body',
                                    isActive(item.href) && 'bg-ice text-brand',
                                )}
                            >
                                {item.label}
                            </Link>
                        ))}
                        <Link href="/applicant" onClick={() => setOpen(false)} className="mt-2 flex items-center gap-2.5 border-t border-[#e4eaf4] px-4 pt-5 pb-2 font-medium text-brand">
                            <Icon name="UserCircle" size={20} /> Applicant portal
                        </Link>
                    </nav>
                )}
            </header>

            <main id="main" className="flex-1">
                {children}
            </main>

            <footer data-dark className="relative overflow-hidden bg-navy text-white/70">
                <Container className="relative pt-20 pb-12">
                    <div className="grid gap-12 sm:grid-cols-2 lg:grid-cols-[1.65fr_0.82fr_1.24fr_1.05fr] lg:gap-0">
                        <div className="lg:pr-14">
                            <img
                                    src="/images/logo.png"
                                    alt="Allos Co. Ltd"
                                    className="-ml-1 h-20 w-auto brightness-0 invert"
                                />
                            <p className="mt-7 text-[15px] leading-relaxed">
                                A Tanzania-based software development and
                                technology solutions company building intelligent
                                systems that help organizations operate
                                efficiently, securely and intelligently.
                            </p>
                            <ul className="mt-7 flex gap-2.5">
                                {company.social.map((s) => (
                                    <li key={s.label}>
                                        <a
                                            href={s.url!}
                                            aria-label={s.label}
                                            rel="noopener"
                                            target="_blank"
                                            className="grid size-10 place-items-center rounded-lg border border-white/10 bg-white/5 hover:bg-white/15"
                                        >
                                            <Icon name={s.icon} />
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <FooterList
                            title="Quick Links"
                            links={[...nav.map((n) => [n.label, n.href]), ['Applicant portal', '/applicant']]}
                        />
                        <FooterList
                            title="Our Services"
                            links={footerServices}
                        />
                        <div>
                            <h2 className="font-bold text-white">
                                Contact Information
                            </h2>
                            <ul className="mt-6 space-y-5 text-[15px]">
                                <li className="flex gap-3">
                                    <Icon
                                        name="EnvelopeSimple"
                                        className="mt-1 text-cyan-brand"
                                    />
                                    <a
                                        href={`mailto:${company.email}`}
                                        className="hover:text-white"
                                    >
                                        {company.email}
                                    </a>
                                </li>
                                <li className="flex gap-3">
                                    <Icon
                                        name="Phone"
                                        className="mt-1 text-cyan-brand"
                                    />
                                    <a
                                        href={`tel:${company.phone.replaceAll(' ', '')}`}
                                        className="hover:text-white"
                                    >
                                        {company.phone}
                                    </a>
                                </li>
                                <li className="flex gap-3">
                                    <Icon
                                        name="MapPin"
                                        className="mt-1 text-cyan-brand"
                                    />
                                    <address className="leading-normal not-italic">
                                        {company.address.split('\n').map((line) => (
                                            <span key={line} className="block">
                                                {line}
                                            </span>
                                        ))}
                                    </address>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div className="mt-16 flex flex-wrap items-center justify-between gap-4 border-t border-white/10 pt-8 text-sm">
                        <p>
                            © {new Date().getFullYear()} {company.name}. All
                            Rights Reserved.
                        </p>
                        <p className="flex items-center gap-2 font-bold text-white">
                            <Infinity
                                className="w-5 text-cyan-brand"
                                width={18}
                            />
                            Your Success, Our Code.
                        </p>
                    </div>
                </Container>
            </footer>
        </div>
    );
}

function FooterList({ title, links }: { title: string; links: string[][] }) {
    return (
        <div>
            <h2 className="font-bold text-white">{title}</h2>
            <ul className="mt-6 space-y-3 text-[15px]">
                {links.map(([label, href]) => (
                    <li key={label}>
                        <Link href={href} className="hover:text-white">
                            {label}
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}
