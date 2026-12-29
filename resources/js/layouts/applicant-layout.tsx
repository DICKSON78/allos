import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { Button, Note } from '@/components/applicant/ui';
import { Container, Room } from '@/components/site/ui';
import { cn } from '@/lib/utils';

const tabs: [string, string, IconName][] = [
    ['/applicant', 'My applications', 'Briefcase'],
    ['/applicant/profile', 'Profile', 'IdentificationCard'],
    ['/applicant/settings', 'Settings', 'GearSix'],
];

/** Between the header and the footer of the website: the menu of the person who applies. */
export default function ApplicantLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage();
    const path = url.split(/[?#]/)[0];
    const me = props.applicant;
    const [sending, setSending] = useState(false);
    const active = (href: string) => (href === '/applicant' ? path === href || path.startsWith('/applicant/applications') : path === href);

    return (
        <div data-own-motion className="relative">
            <div className="absolute inset-x-0 top-0 h-96 overflow-hidden"><Room /></div>
            <Container className="relative max-w-5xl pt-10 pb-24 lg:pt-14">
                {me && (
                    <div className="mb-8 flex flex-wrap items-center justify-between gap-3">
                        <nav aria-label="Applicant portal" className="flex gap-1.5 overflow-x-auto rounded-2xl border border-[#e2e8f0] bg-white p-1.5 max-sm:w-full">
                            {tabs.map(([href, name, icon]) => (
                                <Link key={href} href={href} aria-current={active(href) ? 'page' : undefined} className={cn('flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-medium whitespace-nowrap max-sm:flex-1 max-sm:justify-center max-sm:px-2.5', active(href) ? 'bg-brand text-white' : 'text-body hover:bg-ice hover:text-brand')}>
                                    <Icon name={icon} size={18} className="max-sm:hidden" /> {name}
                                    {href === '/applicant' && me.unread > 0 && <span className="grid min-w-5 place-items-center rounded-full bg-cyan-brand px-1.5 text-xs text-white" aria-label={`${me.unread} new messages`}>{me.unread}</span>}
                                </Link>
                            ))}
                        </nav>
                        <button type="button" onClick={() => router.post('/applicant/logout')} className="flex items-center gap-2 px-2 py-2 text-sm font-medium text-body hover:text-brand">
                            <Icon name="SignOut" size={18} /> Sign out
                        </button>
                    </div>
                )}
                {me?.verify && (
                    <div className="mb-6">
                        <Note icon="EnvelopeSimple" tone="amber">
                            <p className="min-w-0 flex-1 basis-60">Confirm your email address before you apply. We sent a link to <strong className="font-semibold break-all">{me.email}</strong>.</p>
                            <Button small variant="outline" disabled={sending} onClick={() => router.post('/applicant/verify', {}, { preserveScroll: true, onStart: () => setSending(true), onFinish: () => setSending(false) })}>Send it again</Button>
                        </Note>
                    </div>
                )}
                {children}
            </Container>
        </div>
    );
}
