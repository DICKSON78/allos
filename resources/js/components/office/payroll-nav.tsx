import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { formatMoney } from '@/lib/format';
import { t } from '@/lib/i18n';

const pages: { path: string; label: string; icon: IconName }[] = [
    { path: '', label: 'Payrolls', icon: 'Money' },
    { path: '/employees', label: 'Employees', icon: 'UsersThree' },
    { path: '/salaries', label: 'Salary planning', icon: 'ChartLineUp' },
    { path: '/structure', label: 'Grades and components', icon: 'Stack' },
    { path: '/rates', label: 'Tax and rates', icon: 'SlidersHorizontal' },
];

export function PayrollNav() {
    const path = usePage().url.split(/[?#]/)[0].replace('/office/payroll', '');

    return (
        <nav className="tabs mb-5" aria-label={t('Payroll')}>
            {pages.map((p) => (
                <Link
                    key={p.path}
                    href={`/office/payroll${p.path}`}
                    className="tab"
                    aria-selected={
                        p.path === ''
                            ? path === '' || path.startsWith('/runs')
                            : path.startsWith(p.path)
                    }
                    role="tab"
                >
                    <Icon name={p.icon} size={14} />
                    {t(p.label)}
                </Link>
            ))}
        </nav>
    );
}

export const tzs = (amount: number) => formatMoney(amount, 'TZS');

/** Rates are stored in basis points: 1250 is 12.5%. */
export const percent = (basisPoints: number) => `${basisPoints / 100}%`;

export const money = 'text-right tabular-nums whitespace-nowrap';
