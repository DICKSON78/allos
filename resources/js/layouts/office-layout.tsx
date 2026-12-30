import { addIcons } from '@/components/icon';
import { officeIcons } from '@/components/icon-office';
import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { CallDock } from '@/components/office/chat/call-dock';
import {
    QuietDialog,
    StatusDialog,
} from '@/components/office/chat/status';
import { setCaller } from '@/lib/call';
import { prepareDevice, turnPushOff, useInstall } from '@/lib/device';
import { t } from '@/lib/i18n';
import { useOfficeConnection, useRealtime } from '@/lib/realtime';
import type { NotificationEvent } from '@/lib/realtime';

addIcons(officeIcons);

type Item = { path: string; label: string; icon: IconName; can?: string; when?: 'assesses' };

const groups: { label: string; items: Item[] }[] = [
    {
        label: 'Overview',
        items: [
            { path: '/office', label: 'Dashboard', icon: 'SquaresFour' },
            { path: '/office/chat', label: 'Chat', icon: 'ChatsCircle', can: 'open.chat' },
            { path: '/office/approvals', label: 'Approvals', icon: 'CheckCircle' },
            { path: '/office/meetings', label: 'Meetings', icon: 'VideoCamera', can: 'open.meetings' },
            { path: '/office/calendar', label: 'Calendar', icon: 'CalendarBlank', can: 'open.meetings' },
            { path: '/office/reception', label: 'Reception', icon: 'Headset', can: 'reception.manage' },
            {
                path: '/office/announcements',
                label: 'Announcements',
                icon: 'Megaphone',
            },
        ],
    },
    {
        label: 'Work',
        items: [
            { path: '/office/projects', label: 'Projects', icon: 'Kanban', can: 'open.projects' },
            { path: '/office/my-tasks', label: 'My tasks', icon: 'ListChecks', can: 'open.projects' },
            { path: '/office/support', label: 'Support', icon: 'Lifebuoy', can: 'open.support' },
        ],
    },
    {
        label: 'People',
        items: [
            { path: '/office/people', label: 'Employees', icon: 'UsersThree', can: 'open.people' },
            { path: '/office/attendance', label: 'Attendance', icon: 'ClockUser', can: 'open.attendance' },
            { path: '/office/leave', label: 'Leave', icon: 'CalendarCheck', can: 'open.leave' },
            { path: '/office/overtime', label: 'Overtime', icon: 'Timer', can: 'open.overtime' },
            { path: '/office/vacancies', label: 'Recruitment', icon: 'Briefcase', can: 'careers.manage' },
            { path: '/office/assessments', label: 'Candidates to assess', icon: 'ClipboardText', when: 'assesses' },
        ],
    },
    {
        label: 'Pay',
        items: [
            {
                path: '/office/payroll',
                label: 'Payroll',
                icon: 'Money',
                can: 'payroll.view',
            },
            { path: '/office/my-pay', label: 'My pay', icon: 'Wallet' },
            { path: '/office/loans', label: 'Loans', icon: 'Bank', can: 'open.loans' },
        ],
    },
    {
        label: 'Finance',
        items: [
            { path: '/office/finance', label: 'Accounts and report', icon: 'Gauge', can: 'finance.view' },
            { path: '/office/expenses', label: 'Expenses', icon: 'Receipt', can: 'open.expenses' },
            {
                path: '/office/purchases',
                label: 'Purchases',
                icon: 'ShoppingCart',
                can: 'open.purchases',
            },
            {
                path: '/office/bills',
                label: 'Bills',
                icon: 'FileText',
                can: 'spending.approve',
            },
            {
                path: '/office/budgets',
                label: 'Budgets',
                icon: 'Coins',
                can: 'spending.approve',
            },
            {
                path: '/office/invoices',
                label: 'Invoices',
                icon: 'Invoice',
                can: 'finance.manage',
            },
        ],
    },
    {
        label: 'Sales',
        items: [
            { path: '/office/crm', label: 'Sales', icon: 'Gauge', can: 'crm.manage' },
            {
                path: '/office/leads',
                label: 'Leads',
                icon: 'Funnel',
                can: 'crm.manage',
            },
            { path: '/office/deals', label: 'Deals', icon: 'Target', can: 'crm.manage' },
            {
                path: '/office/quotations',
                label: 'Quotations',
                icon: 'FileText',
                can: 'crm.manage',
            },
            { path: '/office/contracts', label: 'Contracts', icon: 'Signature', can: 'contracts.view' },
            {
                path: '/office/clients',
                label: 'Clients',
                icon: 'Handshake',
                can: 'crm.manage',
            },
        ],
    },
    {
        label: 'Office',
        items: [
            { path: '/office/documents', label: 'Documents', icon: 'Folder', can: 'open.documents' },
            { path: '/office/assets', label: 'Assets', icon: 'Laptop', can: 'open.assets' },
            { path: '/office/visitors', label: 'My visitors and mail', icon: 'IdentificationCard', can: 'open.visitors' },
            {
                path: '/office/posts',
                label: 'Website articles',
                icon: 'Article',
                can: 'content.manage',
            },
            {
                path: '/office/portfolio',
                label: 'Website projects',
                icon: 'Globe',
                can: 'content.manage',
            },
            {
                path: '/office/reports',
                label: 'Reports',
                icon: 'ChartLineUp',
                can: 'reports.view',
            },
            { path: '/office/access', label: 'Access', icon: 'ShieldCheck', can: 'users.manage' },
            { path: '/office/audit', label: 'Audit log', icon: 'ClockCounterClockwise', can: 'audit.view' },
            { path: '/office/system', label: 'System', icon: 'HardDrives', can: 'settings.manage' },
            {
                path: '/office/settings',
                label: 'Settings',
                icon: 'GearSix',
                can: 'settings.manage',
            },
        ],
    },
];

export default function OfficeLayout({ children }: { children: ReactNode }) {
    const page = usePage();
    const { user, can, roles, assesses, unread, status, approvals } = page.props.auth;
    const path = page.url.split(/[?#]/)[0];
    const [menuOpen, setMenuOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);
    const [dialog, setDialog] = useState<'status' | 'quiet' | null>(null);
    const profile = useRef<HTMLDivElement>(null);
    const initials = user.name
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');

    useOfficeConnection(user.id);
    useEffect(() => setCaller(user.id), [user.id]);
    useEffect(prepareDevice, []);
    const install = useInstall();
    useRealtime(
        'notification',
        useCallback((n: NotificationEvent) => {
            // The chat already shows messages for the conversation that is open.
            if (!n.quiet && window.location.pathname !== n.url.split('?')[0]) {
                toast(n.title, {
                    description: n.body,
                    action: { label: t('Open'), onClick: () => router.visit(n.url) },
                });
            }

            router.reload({ only: ['auth'] });
        }, []),
    );

    useEffect(() => {
        setMenuOpen(false);
        setProfileOpen(false);
    }, [path]);

    useEffect(() => {
        const close = (e: Event) => {
            const escape = e instanceof KeyboardEvent && e.key === 'Escape';
            const outside =
                e.type === 'pointerdown' &&
                !profile.current?.contains(e.target as Node);

            if (escape || outside) {
                setProfileOpen(false);
            }

            if (escape) {
                setMenuOpen(false);
            }
        };
        document.addEventListener('pointerdown', close);
        document.addEventListener('keydown', close);

        return () => {
            document.removeEventListener('pointerdown', close);
            document.removeEventListener('keydown', close);
        };
    }, []);

    const waiting = Object.keys(approvals ?? {}).length;
    const isActive = (p: string) =>
        p === '/office'
            ? path === p
            : path === p ||
              path.startsWith(`${p}/`) ||
              (p === '/office/approvals' && path === '/office/my-signature') ||
              (p === '/office/projects' &&
                  /^\/office\/(tasks\/|project-time|workload)/.test(path)) ||
              (p === '/office/attendance' &&
                  /^\/office\/(timesheets|schedule)/.test(path)) ||
              (p === '/office/assets' &&
                  /^\/office\/(asset-|my-equipment|stock)/.test(path)) ||
              (p === '/office/finance' &&
                  /^\/office\/(accounts|ageing|suppliers|finance-report)/.test(path)) ||
              (p === '/office/invoices' && path.startsWith('/office/recurring-invoices')) ||
              (p === '/office/crm' &&
                  /^\/office\/(follow-ups|price-list|sales-report)/.test(path)) ||
              (p === '/office/clients' && path === '/office/contacts') ||
              (p === '/office/vacancies' &&
                  /^\/office\/(candidates|applicants|interviews|assessments|offers|recruitment-report)/.test(path));

    const sidebar = (
        <>
            <div className="sidebar-brand">
                <Link href="/office" className="sidebar-brand-link">
                    <span className="rounded-xl bg-white px-3 py-1.5">
                        <img
                            src="/images/logo.png"
                            alt="Allos Co. Ltd"
                            className="h-10 w-auto"
                        />
                    </span>
                    <span className="sidebar-brand-title">{t('Office')}</span>
                </Link>
                <button
                    type="button"
                    onClick={() => setMenuOpen(false)}
                    className="text-white/60 hover:text-white md:hidden"
                    aria-label={t('Close menu')}
                >
                    <Icon name="X" size={20} />
                </button>
            </div>
            <nav
                className="sidebar-nav sidebar-scroll"
                aria-label={t('Main menu')}
            >
                {groups.map((g) => {
                    const items = g.items.filter(
                        (i) =>
                            (!i.can || can.includes(i.can)) &&
                            // Recruiters have this inside Recruitment.
                            (!i.when || (assesses && !can.includes('careers.manage'))),
                    );

                    return (
                        items.length > 0 && (
                            <div key={g.label}>
                                <p className="sidebar-group-label">
                                    {t(g.label)}
                                </p>
                                <div className="space-y-0.5">
                                    {items.map((i) => (
                                        <Link
                                            key={i.path}
                                            href={i.path}
                                            className="sidebar-item"
                                            data-active={isActive(i.path)}
                                            aria-current={
                                                isActive(i.path)
                                                    ? 'page'
                                                    : undefined
                                            }
                                        >
                                            <Icon name={i.icon} size={20} />
                                            <span className="flex-1">{t(i.label)}</span>
                                            {i.path === '/office/approvals' && waiting > 0 && (
                                                <b className="grid min-w-5 place-items-center rounded-full bg-white px-1.5 text-xs leading-5 text-(--o-primary-dark)" title={t('Waiting for you')}>{waiting}</b>
                                            )}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        )
                    );
                })}
            </nav>
            <div className="sidebar-footer">
                <div className="sidebar-user">
                    <span className="sidebar-avatar">{initials}</span>
                    <div className="min-w-0 flex-1">
                        <p className="sidebar-user-name">{user.name}</p>
                        <p className="sidebar-user-role">
                            {roles.map((r) => t(r)).join(', ')}
                        </p>
                    </div>
                </div>
            </div>
        </>
    );

    return (
        <div className="app-shell font-(family-name:--o-font) text-sm text-(--o-text) [&_h1]:font-(family-name:--o-font) [&_h2]:font-(family-name:--o-font) [&_h3]:font-(family-name:--o-font)">
            <aside className="sidebar-panel hidden md:flex">{sidebar}</aside>
            {menuOpen && (
                <>
                    <div
                        className="fixed inset-0 z-40 bg-slate-950/50 md:hidden"
                        onClick={() => setMenuOpen(false)}
                    />
                    <div className="sidebar-panel fixed! inset-y-0 left-0 z-50 flex bg-(--o-shell-surface)! md:hidden">
                        {sidebar}
                    </div>
                </>
            )}
            <div className="main-column overflow-hidden">
                <header className="topbar">
                    <div className="topbar-left">
                        <button
                            type="button"
                            onClick={() => setMenuOpen(true)}
                            className="text-white/80 hover:text-white md:hidden"
                            aria-label={t('Open menu')}
                        >
                            <Icon name="List" size={22} />
                        </button>
                        <Clock />
                    </div>
                    <div className="topbar-right">
                        <RunningTimer />
                        <Link
                            href="/office/notifications"
                            className="icon-circle relative"
                            aria-label={
                                unread
                                    ? t('Notifications, :n unread', {
                                          n: unread,
                                      })
                                    : t('Notifications')
                            }
                        >
                            <Icon
                                name={status?.quiet ? 'BellSlash' : 'Bell'}
                                size={20}
                            />
                            {unread > 0 && (
                                <span className="notification-badge" />
                            )}
                        </Link>
                        <div className="dropdown-anchor" ref={profile}>
                            <button
                                type="button"
                                onClick={() => setProfileOpen(!profileOpen)}
                                className="profile-chip"
                                aria-expanded={profileOpen}
                            >
                                <span className="profile-avatar">
                                    {initials}
                                </span>
                                <span className="profile-name">
                                    {user.name}
                                </span>
                                <Icon
                                    name="CaretDown"
                                    size={12}
                                    className="text-white/70"
                                />
                            </button>
                            {profileOpen && (
                                <div className="dropdown-panel">
                                    <div className="dropdown-header">
                                        <span className="dropdown-avatar">
                                            {initials}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="dropdown-name truncate">
                                                {user.name}
                                            </p>
                                            <p className="dropdown-email truncate">
                                                {user.email}
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        className="dropdown-item"
                                        onClick={() => {
                                            setProfileOpen(false);
                                            setDialog('status');
                                        }}
                                    >
                                        {status?.emoji ? (
                                            <span className="w-[18px] text-center">
                                                {status.emoji}
                                            </span>
                                        ) : (
                                            <Icon name="Smiley" size={18} />
                                        )}
                                        <span className="truncate">
                                            {status?.text ||
                                                t('Set your status')}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        className="dropdown-item"
                                        onClick={() => {
                                            setProfileOpen(false);
                                            setDialog('quiet');
                                        }}
                                    >
                                        <Icon
                                            name={status?.quiet ? 'Moon' : 'Bell'}
                                            size={18}
                                        />
                                        {t(
                                            status?.quiet
                                                ? 'Do not disturb is on'
                                                : 'Notifications',
                                        )}
                                    </button>
                                    <div className="dropdown-divider" />
                                    <Link
                                        href={`/office/people/${user.id}`}
                                        className="dropdown-item"
                                    >
                                        <Icon
                                            name="IdentificationCard"
                                            size={18}
                                        />
                                        {t('My employee file')}
                                    </Link>
                                    <Link
                                        href="/settings/profile"
                                        className="dropdown-item"
                                    >
                                        <Icon name="UserCircle" size={18} />
                                        {t('My account')}
                                    </Link>
                                    <Link
                                        href="/settings/security"
                                        className="dropdown-item"
                                    >
                                        <Icon name="ShieldCheck" size={18} />
                                        {t('Security')}
                                    </Link>
                                    {install && (
                                        <button
                                            type="button"
                                            className="dropdown-item"
                                            onClick={install}
                                        >
                                            <Icon
                                                name="DeviceMobile"
                                                size={18}
                                            />
                                            {t('Install as an app')}
                                        </button>
                                    )}
                                    <Link href="/" className="dropdown-item">
                                        <Icon name="Globe" size={18} />
                                        {t('Website')}
                                    </Link>
                                    <div className="dropdown-divider" />
                                    <button
                                        type="button"
                                        className="dropdown-item"
                                        onClick={() => {
                                            // This device must not show the next person my messages.
                                            const out = () =>
                                                router.post('/logout');
                                            turnPushOff().then(out, out);
                                        }}
                                    >
                                        <Icon name="SignOut" size={18} />
                                        {t('Sign out')}
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </header>
                {/* Full navigation of the sheet resets its scroll position. */}
                <main key={path} className="content-area content-sheet">
                    {children}
                </main>
            </div>
            <CallDock />
            {dialog === 'status' && (
                <StatusDialog onClose={() => setDialog(null)} />
            )}
            {dialog === 'quiet' && (
                <QuietDialog onClose={() => setDialog(null)} />
            )}
        </div>
    );
}

/** The clock somebody started on a task, visible on every page until it stops. */
function RunningTimer() {
    const { timer } = usePage().props;
    const [now, setNow] = useState(() => Date.now());
    useEffect(() => {
        const id = setInterval(() => setNow(Date.now()), 15000);

        return () => clearInterval(id);
    }, []);

    if (!timer) {
        return null;
    }

    const minutes = Math.max(
        0,
        Math.floor((now - new Date(timer.started_at).getTime()) / 60000),
    );

    return (
        <span className="inline-flex items-center gap-2 rounded-full bg-white/10 py-1 pr-1 pl-3 text-xs text-white">
            <Link
                href={`/office/tasks/${timer.task_id}`}
                title={timer.task.title}
                className="hover:underline"
            >
                {timer.task.project.key}-{timer.task.number}{' '}
                <strong className="tabular-nums">
                    {Math.floor(minutes / 60)}:
                    {String(minutes % 60).padStart(2, '0')}
                </strong>
            </Link>
            <button
                type="button"
                className="grid size-7 place-items-center rounded-full bg-white text-(--o-primary-dark)"
                aria-label={t('Stop the clock')}
                title={t('Stop the clock')}
                onClick={() =>
                    router.post(
                        '/office/timer/stop',
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                <Icon name="Stop" size={14} />
            </button>
        </span>
    );
}

function Clock() {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const id = setInterval(() => setNow(new Date()), 15000);

        return () => clearInterval(id);
    }, []);

    return (
        <>
            <span className="topbar-meta hidden lg:inline-flex">
                <Icon name="CalendarBlank" size={16} />
                <strong>
                    {now.toLocaleDateString('en-GB', {
                        weekday: 'long',
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    })}
                </strong>
            </span>
            <span className="topbar-divider hidden lg:block" />
            <span className="topbar-meta hidden lg:inline-flex">
                <Icon name="Clock" size={16} />
                <strong>
                    {now.toLocaleTimeString('en-GB', {
                        hour: '2-digit',
                        minute: '2-digit',
                    })}
                </strong>
            </span>
        </>
    );
}
