import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { t } from '@/lib/i18n';

const items: { href: string; label: string; icon: IconName }[] = [
    { href: '/settings/profile', label: 'Profile', icon: 'UserCircle' },
    { href: '/settings/security', label: 'Security', icon: 'ShieldCheck' },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { url } = usePage();

    return (
        <div>
            <div className="page-heading mb-6">
                <div className="icon-tile">
                    <Icon name="GearSix" size={20} />
                </div>
                <div>
                    <p className="page-title">{t('My account')}</p>
                    <p className="page-subtitle">
                        {t('Your profile and sign-in security')}
                    </p>
                </div>
            </div>
            <nav className="tabs mb-5" aria-label={t('Account settings')}>
                {items.map((i) => (
                    <Link
                        key={i.href}
                        href={i.href}
                        className="tab"
                        aria-pressed={url.startsWith(i.href)}
                    >
                        <Icon name={i.icon} size={14} />
                        {t(i.label)}
                    </Link>
                ))}
            </nav>
            <div className="card max-w-2xl space-y-12">{children}</div>
        </div>
    );
}
