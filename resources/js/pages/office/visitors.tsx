import { usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Pagination,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Paginated, Person } from '@/types/office';

type Visitor = {
    id: number;
    name: string;
    organization: string | null;
    phone: string | null;
    purpose: string | null;
    host: Person | null;
    expected_at: string | null;
    checked_in_at: string | null;
    checked_out_at: string | null;
};

export default function Visitors({
    visitors,
    users,
}: {
    visitors: Paginated<Visitor>;
    users: Option[];
}) {
    const manage = usePage().props.auth.can.includes('office.manage');

    return (
        <>
            <PageHeader
                title={t('Visitors')}
                subtitle={t(
                    manage
                        ? 'Who is expected and who is in the office'
                        : 'Guests you are expecting',
                )}
                icon="IdentificationCard"
            >
                <FormDialog
                    trigger={t('Register visitor')}
                    icon="Plus"
                    title={t('Register visitor')}
                    fields={[
                        { name: 'name', label: 'Name', required: true },
                        {
                            name: 'organization',
                            label: 'Organization',
                            half: true,
                        },
                        { name: 'phone', label: 'Phone', half: true },
                        { name: 'purpose', label: 'Purpose of visit' },
                        ...(manage
                            ? [
                                  {
                                      name: 'host_id',
                                      label: 'Visiting',
                                      type: 'select' as const,
                                      options: users,
                                      none: 'Nobody in particular',
                                      half: true,
                                  },
                              ]
                            : []),
                        {
                            name: 'expected_at',
                            label: 'Expected',
                            type: 'datetime-local',
                            half: true,
                        },
                    ]}
                    action="/office/visitors"
                    submit="Register"
                />
            </PageHeader>
            <DataTable
                rows={visitors.data}
                empty={t('No visitors yet.')}
                icon="IdentificationCard"
                columns={[
                    {
                        label: 'Visitor',
                        cell: (v) => (
                            <>
                                <span className="font-medium">{v.name}</span>
                                <p className="text-xs text-(--o-muted)">
                                    {[v.organization, v.phone, v.purpose]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </>
                        ),
                    },
                    { label: 'Visiting', cell: (v) => v.host?.name ?? '–' },
                    {
                        label: 'Expected',
                        cell: (v) => formatDateTime(v.expected_at),
                    },
                    {
                        label: 'In',
                        cell: (v) => formatDateTime(v.checked_in_at),
                    },
                    {
                        label: 'Out',
                        cell: (v) => formatDateTime(v.checked_out_at),
                    },
                    ...(manage
                        ? [
                              {
                                  label: 'Actions',
                                  className: 'text-right',
                                  cell: (v: Visitor) =>
                                      !v.checked_in_at ? (
                                          <ActionButton
                                              href={`/office/visitors/${v.id}/in`}
                                              icon="SignIn"
                                              variant="primary"
                                          >
                                              {t('Check in')}
                                          </ActionButton>
                                      ) : (
                                          !v.checked_out_at && (
                                              <ActionButton
                                                  href={`/office/visitors/${v.id}/out`}
                                                  icon="SignOut"
                                              >
                                                  {t('Check out')}
                                              </ActionButton>
                                          )
                                      ),
                              },
                          ]
                        : []),
                ]}
            />
            <Pagination page={visitors} />
        </>
    );
}
