import { usePage } from '@inertiajs/react';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Assignment = {
    id: number;
    user: Person;
    assigned_at: string;
    returned_at: string | null;
    note: string | null;
};

type Asset = {
    id: number;
    tag: string;
    name: string;
    category: string;
    serial_number: string | null;
    purchased_on: string | null;
    status: string;
    current_assignment: Assignment | null;
    assignments?: Assignment[];
};

const fields: FieldDef[] = [
    { name: 'tag', label: 'Tag', required: true, half: true, placeholder: 'AL-0001' },
    { name: 'category', label: 'Category', required: true, half: true },
    { name: 'name', label: 'Name', required: true },
    { name: 'serial_number', label: 'Serial number', half: true },
    { name: 'purchased_on', label: 'Purchased', type: 'date', half: true },
];

export default function Assets({
    assets,
    users,
}: {
    assets: Asset[];
    users: Option[];
}) {
    const manage = usePage().props.auth.can.includes('assets.manage');

    return (
        <>
            <PageHeader
                title={t('Assets')}
                subtitle={t(
                    manage
                        ? 'Office equipment and who has it'
                        : 'Office equipment in your care',
                )}
                icon="Laptop"
            >
                {manage && (
                    <FormDialog
                        trigger={t('Add asset')}
                        icon="Plus"
                        title={t('Add asset')}
                        fields={fields}
                        action="/office/assets"
                    />
                )}
            </PageHeader>
            <DataTable
                rows={assets}
                empty={t(
                    manage ? 'No assets yet.' : 'No equipment is assigned to you.',
                )}
                icon="Laptop"
                columns={[
                    {
                        label: 'Asset',
                        cell: (a) => (
                            <>
                                <span className="font-medium">{a.name}</span>
                                <p className="text-xs text-(--o-muted)">
                                    {a.tag} · {a.category}
                                    {a.serial_number && ` · ${a.serial_number}`}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'With',
                        cell: (a) => (
                            <>
                                {a.current_assignment?.user.name ?? '–'}
                                {!!a.assignments?.length && (
                                    <details className="text-xs text-(--o-muted)">
                                        <summary className="cursor-pointer">
                                            {t('History')}
                                        </summary>
                                        <ul className="mt-1 space-y-1">
                                            {a.assignments.map((h) => (
                                                <li key={h.id}>
                                                    {h.user.name},{' '}
                                                    {formatDate(h.assigned_at)}{' '}
                                                    –{' '}
                                                    {h.returned_at
                                                        ? formatDate(
                                                              h.returned_at,
                                                          )
                                                        : t('now')}
                                                    {h.note && ` · ${h.note}`}
                                                </li>
                                            ))}
                                        </ul>
                                    </details>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (a) => <Status value={a.status} />,
                    },
                    ...(manage
                        ? [
                              {
                                  label: 'Actions',
                                  className: 'text-right',
                                  cell: (a: Asset) => (
                                      <span className="inline-flex gap-1.5">
                                          {a.status === 'available' && (
                                              <>
                                                  <FormDialog
                                                      trigger={t('Assign')}
                                                      icon="UserPlus"
                                                      small
                                                      title={t(
                                                          'Assign :name',
                                                          { name: a.name },
                                                      )}
                                                      fields={[
                                                          {
                                                              name: 'user_id',
                                                              label: 'Employee',
                                                              type: 'select',
                                                              options: users,
                                                          },
                                                          {
                                                              name: 'note',
                                                              label: 'Condition or note',
                                                          },
                                                      ]}
                                                      action={`/office/assets/${a.id}/assign`}
                                                      submit="Assign"
                                                  />
                                                  <ActionButton
                                                      href={`/office/assets/${a.id}/status`}
                                                      data={{
                                                          status: 'repair',
                                                      }}
                                                  >
                                                      {t('To repair')}
                                                  </ActionButton>
                                                  <ActionButton
                                                      href={`/office/assets/${a.id}/status`}
                                                      data={{
                                                          status: 'retired',
                                                      }}
                                                      confirm={t(
                                                          'Retire this asset? Its history is kept.',
                                                      )}
                                                  >
                                                      {t('Retire')}
                                                  </ActionButton>
                                              </>
                                          )}
                                          {a.status === 'assigned' && (
                                              <ActionButton
                                                  href={`/office/assets/${a.id}/return`}
                                                  icon="ArrowUUpLeft"
                                              >
                                                  {t('Returned')}
                                              </ActionButton>
                                          )}
                                          {(a.status === 'repair' ||
                                              a.status === 'retired') && (
                                              <ActionButton
                                                  href={`/office/assets/${a.id}/status`}
                                                  data={{ status: 'available' }}
                                              >
                                                  {t('Back in use')}
                                              </ActionButton>
                                          )}
                                          <FormDialog
                                              icon="PencilSimple"
                                              small
                                              variant="outline"
                                              triggerTitle={t('Edit')}
                                              title={t('Edit asset')}
                                              fields={fields}
                                              initial={{
                                                  tag: a.tag,
                                                  name: a.name,
                                                  category: a.category,
                                                  serial_number:
                                                      a.serial_number,
                                                  purchased_on: a.purchased_on,
                                              }}
                                              action={`/office/assets/${a.id}`}
                                              method="put"
                                          />
                                          {a.assignments?.length === 0 && (
                                              <ActionButton
                                                  href={`/office/assets/${a.id}`}
                                                  method="delete"
                                                  icon="Trash"
                                                  title={t('Delete')}
                                                  confirm={t('Delete this asset?')}
                                              />
                                          )}
                                      </span>
                                  ),
                              },
                          ]
                        : []),
                ]}
            />
        </>
    );
}
