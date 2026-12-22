import { SubNav } from '@/components/office/sub-nav';
import type { SubPage } from '@/components/office/sub-nav';
import { formatMoney } from '@/lib/format';

const pages: SubPage[] = [
    {
        path: '/office/payroll',
        label: 'Payrolls',
        icon: 'Money',
        also: ['/office/payroll/runs/'],
    },
    {
        path: '/office/payroll/employees',
        label: 'Employees',
        icon: 'UsersThree',
    },
    {
        path: '/office/payroll/salaries',
        label: 'Salary planning',
        icon: 'ChartLineUp',
    },
    {
        path: '/office/payroll/structure',
        label: 'Grades and components',
        icon: 'Stack',
    },
    {
        path: '/office/payroll/rates',
        label: 'Tax and rates',
        icon: 'SlidersHorizontal',
    },
];

export const PayrollNav = () => <SubNav name="Payroll" pages={pages} />;

export const tzs = (amount: number) => formatMoney(amount, 'TZS');

/** Rates are stored in basis points: 1250 is 12.5%. */
export const percent = (basisPoints: number) => `${basisPoints / 100}%`;

export const money = 'text-right tabular-nums whitespace-nowrap';
