import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    Avatar,
    Modal,
    DataTable,
    PageHeader,
    Status,
    Tabs,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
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
    invitations: {
        id: number;
        email: string;
        role: string;
        expires_at: string;
    }[];
    roles: string[];
    users: Option[];
};

type Invited = { url: string; email: string; sent: boolean };

type View = 'people' | 'departments' | 'invitations';

export default function People({
    people,
    departments,
    invitations,
    roles,
    users,
}: Props) {
    const { can, user } = usePage().props.auth;
    const manage = can.includes('people.manage');
    const access = can.includes('users.manage');
    const online = useOnline();
    const [view, setView] = useState<View>('people');
    const [query, setQuery] = useState('');
    const [invited, setInvited] = useState<Invited | null>(null);
    const [imported, setImported] = useState<Invited[]>([]);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash;

                if (flash?.invitation) {
                    setInvited(flash.invitation as Invited);
                }

                if (flash?.invitations) {
                    setImported(flash.invitations as Invited[]);
                }
            }),
        [],
    );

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
                            trigger={t('Invite many')}
                            icon="UploadSimple"
                            variant="outline"
                            title={t('Invite many employees')}
                            subtitle={t(
                                'Upload a CSV file with the columns email, role, department and job_title. If one line is wrong, nobody is invited.',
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
                            submit="Create invitations"
                        />
                    </>
                )}
                {access && (
                    <FormDialog
                        trigger={t('Invite')}
                        icon="UserPlus"
                        title={t('Invite an employee')}
                        subtitle={t(
                            'The link to join works for 7 days.',
                        )}
                        fields={[
                            {
                                name: 'email',
                                label: 'Email',
                                type: 'email',
                                required: true,
                            },
                            {
                                name: 'role',
                                label: 'Role',
                                type: 'select',
                                options: roleOptions,
                                half: true,
                            },
                            departmentField,
                            { name: 'job_title', label: 'Job title' },
                        ]}
                        action="/office/invitations"
                        submit="Create invitation"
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
                        ...(access
                            ? [
                                  {
                                      key: 'invitations' as const,
                                      label: 'Invitations',
                                      icon: 'EnvelopeSimple' as const,
                                  },
                              ]
                            : []),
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

            <Modal
                open={!!invited}
                onClose={() => setInvited(null)}
                title={t('Invitation created')}
                subtitle={
                    invited?.sent
                        ? t(
                              'We sent this link to :email. You can also share it yourself.',
                              { email: invited.email },
                          )
                        : t(
                              'Email is not working yet, so send this link to :email yourself, for example by WhatsApp. It is shown only once.',
                              { email: invited?.email ?? '' },
                          )
                }
            >
                <div className="flex gap-2">
                    <input
                        readOnly
                        className="form-input"
                        aria-label={t('Invitation link')}
                        value={invited?.url ?? ''}
                        onFocus={(e) => e.target.select()}
                    />
                    <button
                        type="button"
                        className="btn-primary shrink-0"
                        onClick={() =>
                            navigator.clipboard
                                .writeText(invited?.url ?? '')
                                .then(() => toast.success(t('Link copied.')))
                        }
                    >
                        <Icon name="Copy" size={16} /> {t('Copy')}
                    </button>
                </div>
            </Modal>

            <Modal
                open={imported.length > 0}
                onClose={() => setImported([])}
                title={t('Invitations created')}
                subtitle={t(
                    'The links are shown only once. People marked "not emailed" need theirs from you.',
                )}
                wide
            >
                <ul className="max-h-80 divide-y divide-(--o-border) overflow-y-auto">
                    {imported.map((i) => (
                        <li key={i.email} className="py-2.5">
                            <span className="font-medium">{i.email}</span>
                            {!i.sent && (
                                <span className="badge badge-warning ml-2">
                                    {t('not emailed')}
                                </span>
                            )}
                            <span className="block text-xs break-all text-(--o-muted)">
                                {i.url}
                            </span>
                        </li>
                    ))}
                </ul>
                <div className="modal-footer">
                    <button
                        type="button"
                        className="btn-primary"
                        onClick={() =>
                            navigator.clipboard
                                .writeText(
                                    imported
                                        .map((i) => `${i.email}\t${i.url}`)
                                        .join('\n'),
                                )
                                .then(() => toast.success(t('Links copied.')))
                        }
                    >
                        <Icon name="Copy" size={16} /> {t('Copy all')}
                    </button>
                </div>
            </Modal>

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
                                          t(p.role ?? '–'),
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
                                                  <FormDialog
                                                      icon="Key"
                                                      small
                                                      variant="outline"
                                                      triggerTitle={t('Access')}
                                                      title={t(
                                                          'Access for :name',
                                                          { name: p.name },
                                                      )}
                                                      fields={[
                                                          {
                                                              name: 'role',
                                                              label: 'Role',
                                                              type: 'select',
                                                              options:
                                                                  roleOptions,
                                                          },
                                                          {
                                                              name: 'active',
                                                              label: 'Can sign in',
                                                              type: 'checkbox',
                                                              hint: 'Turning this off signs the person out and keeps their records.',
                                                          },
                                                      ]}
                                                      initial={{
                                                          role:
                                                              p.role ?? 'Staff',
                                                          active: !!p.active,
                                                      }}
                                                      action={`/office/people/${p.id}/access`}
                                                      method="put"
                                                  />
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

            {view === 'invitations' && (
                <DataTable
                    rows={invitations}
                    empty={t('No open invitations.')}
                    columns={[
                        { label: 'Email', cell: (i) => i.email },
                        { label: 'Role', cell: (i) => t(i.role) },
                        {
                            label: 'Valid until',
                            cell: (i) =>
                                new Date(i.expires_at) < new Date() ? (
                                    <Status value="expired" />
                                ) : (
                                    formatDate(i.expires_at)
                                ),
                        },
                        {
                            label: 'Actions',
                            className: 'text-right',
                            cell: (i) => (
                                <ActionButton
                                    href={`/office/invitations/${i.id}`}
                                    method="delete"
                                    icon="X"
                                >
                                    {t('Revoke')}
                                </ActionButton>
                            ),
                        },
                    ]}
                />
            )}
        </>
    );
}
