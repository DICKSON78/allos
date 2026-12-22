import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import type { IconName } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { t } from '@/lib/i18n';

const pages: { path: string; label: string; icon: IconName; can?: string }[] = [
    { path: '/office/attendance', label: 'My attendance', icon: 'ClockUser' },
    { path: '/office/timesheets', label: 'Timesheets', icon: 'FileText' },
    {
        path: '/office/attendance/corrections',
        label: 'Corrections',
        icon: 'PencilSimple',
    },
    {
        path: '/office/attendance/team',
        label: 'Everyone, by day',
        icon: 'UsersThree',
        can: 'leave.approve',
    },
    {
        path: '/office/attendance/report',
        label: 'Month report',
        icon: 'ChartBar',
        can: 'leave.approve',
    },
    {
        path: '/office/schedule',
        label: 'Shifts and holidays',
        icon: 'CalendarBlank',
        can: 'people.manage',
    },
];

export function AttendanceNav() {
    const page = usePage();
    const path = page.url.split(/[?#]/)[0];

    return (
        <nav className="tabs mb-5" aria-label={t('Attendance')} role="tablist">
            {pages
                .filter((p) => !p.can || page.props.auth.can.includes(p.can))
                .map((p) => (
                    <Link
                        key={p.path}
                        href={p.path}
                        className="tab"
                        role="tab"
                        aria-selected={path === p.path}
                    >
                        <Icon name={p.icon} size={14} />
                        {t(p.label)}
                    </Link>
                ))}
        </nav>
    );
}

export const signatureField: FieldDef = {
    name: 'signature',
    label: 'Signature',
    type: 'signature',
};

export type AttendanceRecord = {
    checked_in_at: string;
    checked_out_at: string | null;
};

/** Check in or check out, whichever comes next. */
export function CheckInOut({
    today,
    signature,
}: {
    today: AttendanceRecord | null;
    signature: boolean;
}) {
    if (today?.checked_out_at) {
        return null;
    }

    return today ? (
        <FormDialog
            trigger={t('Check out')}
            icon="SignOut"
            title={t('Check out')}
            subtitle={
                signature
                    ? t('Sign to confirm when you leave.')
                    : t('Your working time ends now.')
            }
            fields={signature ? [signatureField] : []}
            action="/office/attendance/out"
            submit="Check out"
        />
    ) : (
        <FormDialog
            trigger={t('Check in')}
            icon="SignIn"
            title={t('Check in')}
            fields={[
                {
                    name: 'place',
                    label: 'Where are you working today?',
                    type: 'select',
                    options: [
                        { id: 'office', name: t('At the office') },
                        { id: 'remote', name: t('From home') },
                        { id: 'field', name: t('At a client or in the field') },
                    ],
                },
                { name: 'note', label: 'Note', placeholder: t('Optional') },
                ...(signature ? [signatureField] : []),
            ]}
            action="/office/attendance/in"
            submit="Check in"
        />
    );
}

export type Day = {
    date: string;
    status: string;
    text: string | null;
    in: string | null;
    out: string | null;
    place: string | null;
    edited: boolean;
    worked: number;
    late: number;
    early: number;
    extra: number;
};

export type Totals = Record<
    | 'present'
    | 'late_days'
    | 'absent'
    | 'leave'
    | 'holidays'
    | 'open'
    | 'worked'
    | 'late'
    | 'early'
    | 'extra',
    number
>;
