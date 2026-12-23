import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { Accounts } from '@/components/office/accounts';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    Avatar,
    DataTable,
    PageHeader,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { useOnline } from '@/lib/realtime';
import type { Option, Person } from '@/types/office';

type Employee = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    job_title: string | null;
    department_id: number | null;
    department: Option | null;
    started_on?: string | null;
    active?: boolean;
    role?: string;
    /** Has access of their own instead of exactly what the role gives. */
    custom?: boolean;
    staff_number?: string | null;
    /** Whether the viewer may open this person's file. */
    file: boolean;
};

type Props = {
    people: Employee[];
    departments: {
        id: number;
        name: string;
        lead_id: number | null;
        lead: Person | null;
        members_count: number;
    }[];
    roles: string[];
    users: Option[];
};

type View = 'people' | 'departments';

export default function People({
    people,
    departments,
    roles,
    users,
}: Props) {
    const { can, user } = usePage().props.auth;
    const manage = can.includes('people.manage');
    const access = can.includes('users.manage');
    const online = useOnline();
    const [view, setView] = useState<View>('people');
    const [query, setQuery] = useState('');

    const roleOptions = [...roles]
        .reverse()
        .map((r) => ({ id: r, name: t(r) }));
    const departmentField: FieldDef = {
        name: 'department_id',
        label: 'Department',
        type: 'select',
        options: departments,
        none: 'No department',
        half: true,
    };
    const departmentFields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true },
        {
            name: 'lead_id',
            label: 'Head of department',
            type: 'select',
            options: users,
            none: 'Nobody yet',
        },
    ];
    const shown = people.filter((p) =>
        `${p.name} ${p.email} ${p.job_title ?? ''} ${p.staff_number ?? ''}`
            .toLowerCase()
            .includes(query.toLowerCase()),
    );

    return (
        <>
            <PageHeader
                title={t('Employees')}
                subtitle={t('Everyone who works at Allos')}
                icon="UsersThree"
            >
                {access && (
                    <>
                        <a
                            href="/office/people/import-template"
                            className="btn-outline"
                        >
                            <Icon name="DownloadSimple" size={16} />{' '}
                            {t('Sample file')}
                        </a>
                        <FormDialog
                            trigger={t('Add many')}
                            icon="UploadSimple"
                            variant="outline"
                            title={t('Add many employees')}
                            subtitle={t(
                                'Upload a CSV file with the columns name, email, role, phone, department, job_title and started_on. If one line is wrong, nobody is added.',
                            )}
                            fields={[
                                {
                                    name: 'file',
                                    label: 'CSV file',
                                    type: 'file',
                                    required: true,
                                },
                            ]}
                            action="/office/people/import"
                            submit="Add employees"
                        />
                    </>
                )}
                {manage && (
                    <FormDialog
                        trigger={t('New employee')}
                        icon="UserPlus"
                        title={t('New employee')}
                        subtitle={t('The account opens at once. You get a first password to hand over.')}
                        fields={[
                            { name: 'name', label: 'Full name', required: true },
                            { name: 'email', label: 'Work email, to sign in', type: 'email', required: true, half: true },
                            { name: 'phone', label: 'Phone', half: true },
                            { name: 'job_title', label: 'Job title', half: true },
                            departmentField,
                            { name: 'started_on', label: 'First day', type: 'date', half: true },
                            ...(access ? [{ name: 'role', label: 'Role', type: 'select', options: roleOptions, half: true } as FieldDef] : []),
                        ]}
                        initial={{ role: 'Staff', started_on: isoDate() }}
                        action="/office/people"
                        submit="Add employee"
                    />
                )}
            </PageHeader>
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <Tabs<View>
                    name={t('Employees')}
                    active={view}
                    onChange={setView}
                    items={[
                        { key: 'people', label: 'People', icon: 'Users' },
                        {
                            key: 'departments',
                            label: 'Departments',
                            icon: 'TreeStructure',
                        },
                    ]}
                />
                {view === 'people' && (
                    <input
                        type="search"
                        className="form-input max-w-64"
                        placeholder={t('Search')}
                        aria-label={t('Search')}
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                )}
            </div>

            <Accounts />

            {view === 'people' && (
                <DataTable
                    rows={shown}
                    empty={t('Nobody found.')}
                    columns={[
                        {
                            label: 'Name',
                            icon: 'User',
                            cell: (p) => (
                                <span className="flex items-center gap-3">
                                    <Avatar
                                        name={p.name}
                                        online={online.includes(p.id)}
                                    />
                                    <span>
                                        {p.file ? (
                                            <Link
                                                href={`/office/people/${p.id}`}
                                                className="block font-medium text-(--o-primary-dark) hover:underline"
                                            >
                                                {p.name}
                                            </Link>
                                        ) : (
                                            <span className="block font-medium">
                                                {p.name}
                                            </span>
                                        )}
                                        <span className="block text-xs text-(--o-muted)">
                                            {[p.staff_number, p.job_title]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                </span>
                            ),
                        },
                        {
                            label: 'Department',
                            icon: 'TreeStructure',
                            cell: (p) => p.department?.name ?? '–',
                        },
                        {
                            label: 'Contact',
                            icon: 'Phone',
                            cell: (p) => (
                                <>
                                    <a
                                        href={`mailto:${p.email}`}
                                        className="block hover:text-(--o-primary)"
                                    >
                                        {p.email}
                                    </a>
                                    {p.phone && (
                                        <a
                                            href={`tel:${p.phone}`}
                                            className="block text-xs text-(--o-muted)"
                                        >
                                            {p.phone}
                                        </a>
                                    )}
                                </>
                            ),
                        },
                        ...(manage
                            ? [
                                  {
                                      label: 'Started',
                                      cell: (p: Employee) =>
                                          formatDate(p.started_on),
                                  },
                                  {
                                      label: 'Role',
                                      cell: (p: Employee) =>
                                          p.custom ? t(':role, changed', { role: t(p.role ?? '–') }) : t(p.role ?? '–'),
                                  },
                                  {
                                      label: 'Status',
                                      cell: (p: Employee) => (
                                          <Status
                                              value={
                                                  p.active
                                                      ? 'active'
                                                      : 'inactive'
                                              }
                                          />
                                      ),
                                  },
                                  {
                                      label: 'Actions',
                                      className: 'text-right',
                                      cell: (p: Employee) => (
                                          <span className="inline-flex gap-1.5">
                                              <FormDialog
                                                  icon="PencilSimple"
                                                  small
                                                  variant="outline"
                                                  triggerTitle={t('Edit')}
                                                  title={t('Edit employee')}
                                                  fields={[
                                                      {
                                                          name: 'name',
                                                          label: 'Name',
                                                          required: true,
                                                      },
                                                      {
                                                          name: 'job_title',
                                                          label: 'Job title',
                                                          half: true,
                                                      },
                                                      departmentField,
                                                      {
                                                          name: 'phone',
                                                          label: 'Phone',
                                                          half: true,
                                                      },
                                                      {
                                                          name: 'started_on',
                                                          label: 'Started',
                                                          type: 'date',
                                                          half: true,
                                                      },
                                                  ]}
                                                  initial={{
                                                      name: p.name,
                                                      job_title: p.job_title,
                                                      department_id:
                                                          p.department_id,
                                                      phone: p.phone,
                                                      started_on:
                                                          p.started_on ?? null,
                                                  }}
                                                  action={`/office/people/${p.id}`}
                                                  method="put"
                                              />
                                              {access && p.id !== user.id && (
                                                  <Link href={`/office/access?person=${p.id}`} className="btn-outline btn-xs" title={t('Access')} aria-label={t('Access')}>
                                                      <Icon name="Key" size={14} />
                                                  </Link>
                                              )}
                                          </span>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
            )}

            {view === 'departments' && (
                <>
                    {manage && (
                        <div className="mb-4">
                            <FormDialog
                                trigger={t('Add department')}
                                icon="Plus"
                                variant="outline"
                                title={t('Add department')}
                                fields={departmentFields}
                                action="/office/departments"
                            />
                        </div>
                    )}
                    <DataTable
                        rows={departments}
                        empty={t('No departments yet.')}
                        columns={[
                            {
                                label: 'Name',
                                cell: (d) => (
                                    <span className="font-medium">
                                        {d.name}
                                    </span>
                                ),
                            },
                            {
                                label: 'Head of department',
                                cell: (d) => d.lead?.name ?? '–',
                            },
                            { label: 'People', cell: (d) => d.members_count },
                            ...(manage
                                ? [
                                      {
                                          label: 'Actions',
                                          className: 'text-right',
                                          cell: (
                                              d: Props['departments'][number],
                                          ) => (
                                              <span className="inline-flex gap-1.5">
                                                  <FormDialog
                                                      icon="PencilSimple"
                                                      small
                                                      variant="outline"
                                                      triggerTitle={t('Edit')}
                                                      title={t(
                                                          'Edit department',
                                                      )}
                                                      fields={departmentFields}
                                                      initial={{
                                                          name: d.name,
                                                          lead_id: d.lead_id,
                                                      }}
                                                      action={`/office/departments/${d.id}`}
                                                      method="put"
                                                  />
                                                  <ActionButton
                                                      href={`/office/departments/${d.id}`}
                                                      method="delete"
                                                      icon="Trash"
                                                      title={t('Delete')}
                                                      confirm={t(
                                                          'Delete this department? Its people stay, without a department.',
                                                      )}
                                                  />
                                              </span>
                                          ),
                                      },
                                  ]
                                : []),
                        ]}
                    />
                </>
            )}

        </>
    );
}
