import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { t } from '@/lib/i18n';

export type SubPage = {
    path: string;
    label: string;
    icon: IconName;
    can?: string;
    /** Other addresses that belong to this page. */
    also?: string[];
};

/** The pages of one subsystem, without the ones a person may not open. */
export function SubNav({ name, pages }: { name: string; pages: SubPage[] }) {
    const page = usePage();
    const path = page.url.split(/[?#]/)[0];
    const nav = useRef<HTMLElement>(null);

    // On a phone the line slides, so the page that is open is brought into view.
    useEffect(() => {
        const open = nav.current?.querySelector<HTMLElement>('[aria-current]');

        if (nav.current && open) {
            nav.current.scrollLeft = open.offsetLeft - nav.current.offsetLeft - (nav.current.clientWidth - open.offsetWidth) / 2;
        }
    }, [path]);

    return (
        <nav ref={nav} className="tabs scroll-tabs mb-5" aria-label={t(name)}>
            {pages
                .filter((p) => !p.can || page.props.auth.can.includes(p.can))
                .map((p) => {
                    const active =
                        path === p.path ||
                        !!p.also?.some((a) => path.startsWith(a));

                    return (
                        <Link
                            key={p.path}
                            href={p.path}
                            className="tab"
                            aria-pressed={active}
                            aria-current={active ? 'page' : undefined}
                        >
                            <Icon name={p.icon} size={14} />
                            {t(p.label)}
                        </Link>
                    );
                })}
        </nav>
    );
}
