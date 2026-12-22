import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icon';
import { signatureField } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import {
    ActionButton,
    Empty,
    FileLinks,
    PageHeader,
    Panel,
    Status,
    Tabs,
    showErrors,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Attachment, Option, Person } from '@/types/office';

type Review = {
    id: number;
    period: string;
    rating: number;
    achievements: string;
    improvements: string | null;
    goals: string | null;
    employee_comment: string | null;
    status: 'draft' | 'shared' | 'signed';
    created_at: string;
    reviewer: Person | null;
    signatures: SignatureData[];
};

type EmployeeFile = {
    id: number;
    kind: string;
    name: string;
    expires_on: string | null;
    visible: boolean;
    needs_signature: boolean;
    created_at: string;
    adder: Person | null;
    attachments: Attachment[];
    signatures: SignatureData[];
};

type Step = {
    id: number;
    kind: 'joining' | 'leaving';
    title: string;
    done_at: string | null;
    doer: Person | null;
};

type Props = {
    employee: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        job_title: string | null;
        department: Option | null;
        started_on: string | null;
        active: boolean;
    };
    profile: {
        staff_number: string | null;
        manager_id: number | null;
        manager: Person | null;
        born_on?: string | null;
        gender?: string | null;
        address?: string | null;
        emergency_name?: string | null;
        emergency_relation?: string | null;
        emergency_phone?: string | null;
    };
    contract: { type: string; starts_on: string; ends_on: string | null } | null;
    files: EmployeeFile[];
    reviews: Review[];
    steps: Step[];
    open: { equipment: number; loans: number; tasks: number } | null;
    equipment: {
        id: number;
        asset: { id: number; tag: string; name: string };
    }[];
    leave: { id: number; name: string; allowance: number; remaining: number }[];
    projects: { id: number; name: string; status: string }[];
    kinds: string[];
    users: Option[];
    isSelf: boolean;
    isHr: boolean;
    canReview: boolean;
};

const ratings = [
    'Far below expectations',
    'Below expectations',
    'Meets expectations',
    'Above expectations',
    'Outstanding',
];

const reviewFields: FieldDef[] = [
    {
        name: 'period',
        label: 'Period',
        required: true,
        half: true,
        placeholder: 'January – June 2026',
    },
    {
        name: 'rating',
        label: 'Rating',
        type: 'select',
        half: true,
        options: ratings.map((name, i) => ({
            id: i + 1,
            name: `${i + 1} – ${t(name)}`,
        })),
    },
    {
        name: 'achievements',
        label: 'What went well',
        type: 'textarea',
        required: true,
    },
    { name: 'improvements', label: 'What to improve', type: 'textarea' },
    { name: 'goals', label: 'Goals for the next period', type: 'textarea' },
];

type View = 'details' | 'files' | 'reviews' | 'lists';

export default function EmployeePage(props: Props) {
    const { employee, files, reviews, isSelf, isHr } = props;
    const [view, setView] = useState<View>('details');
    const waiting =
        files.filter((f) => f.needs_signature && !f.signatures.length).length +
        reviews.filter((r) => r.status === 'shared').length;

    return (
        <>
            <PageHeader
                title={employee.name}
                subtitle={[employee.job_title, employee.department?.name]
                    .filter(Boolean)
                    .join(' · ')}
                icon="IdentificationCard"
                back="/office/people"
                badge={!employee.active && <Status value="inactive" />}
            />
            {isSelf && waiting > 0 && (
                <p className="card mb-5 flex items-center gap-2.5 border-(--o-primary)! font-medium">
                    <Icon name="PencilSimple" size={18} />
                    {t(
                        'Your signature is needed. Look under Files and Reviews.',
                    )}
                </p>
            )}
            <Tabs<View>
                name={t('Employee file')}
                className="mb-5"
                active={view}
                onChange={setView}
                items={[
                    { key: 'details', label: 'Details', icon: 'User' },
                    ...(isSelf || isHr
                        ? [
                              {
                                  key: 'files' as const,
                                  label: 'Files',
                                  icon: 'Folder' as const,
                              },
                          ]
                        : []),
                    { key: 'reviews', label: 'Reviews', icon: 'Target' },
                    ...(isHr
                        ? [
                              {
                                  key: 'lists' as const,
                                  label: 'Joining and leaving',
                                  icon: 'ListChecks' as const,
                              },
                          ]
                        : []),
                ]}
            />
            {view === 'details' && <Details {...props} />}
            {view === 'files' && <Files {...props} />}
            {view === 'reviews' && <Reviews {...props} />}
            {view === 'lists' && <Lists {...props} />}
        </>
    );
}

function Facts({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-4 sm:grid-cols-2">
            {items.map(([k, v]) => (
                <div key={k} className="min-w-0">
                    <dt className="text-xs text-(--o-muted)">{t(k)}</dt>
                    <dd className="break-words">{v || '–'}</dd>
                </div>
            ))}
        </dl>
    );
}

function Details({
    employee,
    profile,
    contract,
    leave,
    equipment,
    projects,
    users,
    isHr,
    isSelf,
}: Props) {
    const base = `/office/people/${employee.id}`;

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <Panel
                title={t('Work')}
                icon="Briefcase"
                actions={
                    isHr && (
                        <FormDialog
                            trigger={t('Edit')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            title={t('Edit employee file')}
                            fields={[
                                {
                                    name: 'staff_number',
                                    label: 'Staff number',
                                    half: true,
                                    placeholder: 'ALS-001',
                                },
                                {
                                    name: 'manager_id',
                                    label: 'Manager',
                                    type: 'select',
                                    options: users.filter(
                                        (u) => u.id !== employee.id,
                                    ),
                                    none: 'Nobody yet',
                                    half: true,
                                    hint: 'Writes the performance reviews.',
                                },
                                {
                                    name: 'born_on',
                                    label: 'Date of birth',
                                    type: 'date',
                                    half: true,
                                },
                                {
                                    name: 'gender',
                                    label: 'Gender',
                                    type: 'select',
                                    options: ['female', 'male'].map((g) => ({
                                        id: g,
                                        name: label(g),
                                    })),
                                    none: 'Not recorded',
                                    half: true,
                                },
                            ]}
                            initial={{
                                staff_number: profile.staff_number,
                                manager_id: profile.manager_id,
                                born_on: profile.born_on ?? null,
                                gender: profile.gender ?? null,
                            }}
                            action={`${base}/profile`}
                            method="put"
                        />
                    )
                }
            >
                <Facts
                    items={[
                        ['Staff number', profile.staff_number],
                        ['Manager', profile.manager?.name],
                        ['Email', employee.email],
                        ['Started', formatDate(employee.started_on)],
                        ...(isSelf || isHr
                            ? ([
                                  [
                                      'Contract',
                                      contract &&
                                          `${label(contract.type)}, ${formatDate(contract.starts_on)}${contract.ends_on ? ` – ${formatDate(contract.ends_on)}` : ''}`,
                                  ],
                                  [
                                      'Date of birth',
                                      formatDate(profile.born_on),
                                  ],
                                  [
                                      'Gender',
                                      profile.gender && label(profile.gender),
                                  ],
                              ] as [string, ReactNode][])
                            : []),
                    ]}
                />
            </Panel>
            {(isSelf || isHr) && (
                <Panel
                    title={t('Contact')}
                    icon="AddressBook"
                    actions={
                        <FormDialog
                            trigger={t('Edit')}
                            icon="PencilSimple"
                            small
                            variant="outline"
                            title={t('Edit contact details')}
                            fields={[
                                { name: 'phone', label: 'Phone' },
                                { name: 'address', label: 'Home address' },
                                {
                                    name: 'emergency_name',
                                    label: 'Emergency contact',
                                },
                                {
                                    name: 'emergency_relation',
                                    label: 'Relationship',
                                    half: true,
                                },
                                {
                                    name: 'emergency_phone',
                                    label: 'Emergency phone',
                                    half: true,
                                },
                            ]}
                            initial={{
                                phone: employee.phone,
                                address: profile.address ?? null,
                                emergency_name: profile.emergency_name ?? null,
                                emergency_relation:
                                    profile.emergency_relation ?? null,
                                emergency_phone:
                                    profile.emergency_phone ?? null,
                            }}
                            action={`${base}/contact`}
                            method="put"
                        />
                    }
                >
                    <Facts
                        items={[
                            ['Phone', employee.phone],
                            ['Home address', profile.address],
                            [
                                'Emergency contact',
                                [
                                    profile.emergency_name,
                                    profile.emergency_relation,
                                ]
                                    .filter(Boolean)
                                    .join(', '),
                            ],
                            ['Emergency phone', profile.emergency_phone],
                        ]}
                    />
                </Panel>
            )}
            <Panel title={t('Leave this year')} icon="CalendarCheck">
                <ul className="space-y-2">
                    {leave.map((l) => (
                        <li key={l.id} className="flex justify-between gap-3">
                            {l.name}
                            <span className="tabular-nums">
                                {t(':left of :all days left', {
                                    left: l.remaining,
                                    all: l.allowance,
                                })}
                            </span>
                        </li>
                    ))}
                </ul>
            </Panel>
            {(isSelf || isHr) && (
                <Panel title={t('Equipment')} icon="Laptop">
                    {equipment.length === 0 && (
                        <Empty message={t('No equipment.')} icon="Laptop" />
                    )}
                    <ul className="space-y-2">
                        {equipment.map((e) => (
                            <li key={e.id}>
                                <Link
                                    href={`/office/assets/${e.asset.id}`}
                                    className="hover:text-(--o-primary)"
                                >
                                    <span className="text-(--o-muted)">
                                        {e.asset.tag}
                                    </span>{' '}
                                    {e.asset.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
            <Panel title={t('Projects')} icon="Kanban">
                {projects.length === 0 && (
                    <Empty message={t('No projects.')} icon="Kanban" />
                )}
                <ul className="space-y-2">
                    {projects.map((p) => (
                        <li key={p.id} className="flex justify-between gap-3">
                            <Link
                                href={`/office/projects/${p.id}`}
                                className="hover:text-(--o-primary)"
                            >
                                {p.name}
                            </Link>
                            <Status value={p.status} />
                        </li>
                    ))}
                </ul>
            </Panel>
        </div>
    );
}

function Files({ employee, files, kinds, isHr, isSelf }: Props) {
    const base = `/office/people/${employee.id}/files`;

    return (
        <>
            {isHr && !isSelf && (
                <div className="mb-4">
                    <FormDialog
                        trigger={t('Add file')}
                        icon="UploadSimple"
                        title={t('Add a file for :name', {
                            name: employee.name,
                        })}
                        fields={[
                            { name: 'name', label: 'Name', required: true },
                            {
                                name: 'kind',
                                label: 'Type',
                                type: 'select',
                                options: kinds.map((k) => ({
                                    id: k,
                                    name: label(k),
                                })),
                                half: true,
                            },
                            {
                                name: 'expires_on',
                                label: 'Valid until',
                                type: 'date',
                                half: true,
                                hint: 'HR is reminded 30 days before.',
                            },
                            {
                                name: 'file',
                                label: 'File',
                                type: 'file',
                                required: true,
                                hint: 'Up to 20 MB.',
                            },
                            {
                                name: 'visible',
                                label: 'The employee can see it',
                                type: 'checkbox',
                            },
                            {
                                name: 'needs_signature',
                                label: 'The employee has to sign it',
                                type: 'checkbox',
                            },
                        ]}
                        initial={{ visible: true }}
                        action={base}
                        submit="Add file"
                    />
                </div>
            )}
            {files.length === 0 && (
                <div className="card">
                    <Empty message={t('No files yet.')} icon="Folder" />
                </div>
            )}
            <div className="grid gap-4 lg:grid-cols-2">
                {files.map((f) => (
                    <article key={f.id} className="card min-w-0">
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <h2 className="font-semibold">{f.name}</h2>
                                <p className="text-xs text-(--o-muted)">
                                    {[
                                        label(f.kind),
                                        formatDate(f.created_at),
                                        f.adder?.name,
                                        f.expires_on &&
                                            t('valid until :date', {
                                                date: formatDate(f.expires_on),
                                            }),
                                        !f.visible && t('hidden from employee'),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </div>
                            {isHr && !isSelf && (
                                <ActionButton
                                    href={`${base}/${f.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t(
                                        f.signatures.length
                                            ? 'This file is signed. Delete it together with the signature?'
                                            : 'Delete this file?',
                                    )}
                                />
                            )}
                        </div>
                        <p className="mt-3">
                            <FileLinks files={f.attachments} />
                        </p>
                        {f.needs_signature &&
                            (f.signatures[0] ? (
                                <div className="mt-3">
                                    <SignatureView
                                        signature={f.signatures[0]}
                                    />
                                </div>
                            ) : isSelf ? (
                                <div className="mt-4">
                                    <FormDialog
                                        trigger={t('Sign')}
                                        icon="PencilSimple"
                                        title={t('Sign :name', {
                                            name: f.name,
                                        })}
                                        subtitle={t(
                                            'Open the file and read it first. By signing you agree with it.',
                                        )}
                                        fields={[signatureField]}
                                        action={`${base}/${f.id}/sign`}
                                        submit="Sign"
                                    />
                                </div>
                            ) : (
                                <p className="mt-3">
                                    <span className="badge badge-warning">
                                        {t('Not signed yet')}
                                    </span>
                                </p>
                            ))}
                    </article>
                ))}
            </div>
        </>
    );
}

function Reviews({ employee, reviews, canReview, isSelf }: Props) {
    const base = `/office/people/${employee.id}/reviews`;

    return (
        <>
            {canReview && (
                <div className="mb-4">
                    <FormDialog
                        trigger={t('New review')}
                        icon="Plus"
                        title={t('Review :name', { name: employee.name })}
                        subtitle={t(
                            'It stays a draft until you share it with the employee.',
                        )}
                        fields={reviewFields}
                        initial={{ rating: 3 }}
                        action={base}
                        submit="Save draft"
                        wide
                    />
                </div>
            )}
            {reviews.length === 0 && (
                <div className="card">
                    <Empty message={t('No reviews yet.')} icon="Target" />
                </div>
            )}
            <div className="grid gap-4">
                {reviews.map((r) => (
                    <article key={r.id} className="card">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="font-semibold">{r.period}</h2>
                                <p className="text-xs text-(--o-muted)">
                                    {r.reviewer?.name} ·{' '}
                                    {formatDate(r.created_at)}
                                </p>
                            </div>
                            <Status value={r.status} />
                        </div>
                        <p className="mt-3 flex items-center gap-3">
                            <span className="flex gap-1" aria-hidden="true">
                                {ratings.map((name, i) => (
                                    <span
                                        key={name}
                                        className={`h-2 w-7 rounded-full ${i < r.rating ? 'bg-(--o-primary)' : 'bg-(--o-primary-light)'}`}
                                    />
                                ))}
                            </span>
                            <strong>
                                {r.rating}/5 {t(ratings[r.rating - 1])}
                            </strong>
                        </p>
                        <dl className="mt-4 grid gap-4 md:grid-cols-2">
                            {(
                                [
                                    ['What went well', r.achievements],
                                    ['What to improve', r.improvements],
                                    ['Goals for the next period', r.goals],
                                    [
                                        'Comment of the employee',
                                        r.employee_comment,
                                    ],
                                ] as const
                            )
                                .filter(([, v]) => v)
                                .map(([k, v]) => (
                                    <div key={k}>
                                        <dt className="text-xs text-(--o-muted)">
                                            {t(k)}
                                        </dt>
                                        <dd className="whitespace-pre-line">
                                            {v}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                        {r.signatures[0] && (
                            <div className="mt-4">
                                <SignatureView signature={r.signatures[0]} />
                            </div>
                        )}
                        {isSelf && r.status === 'shared' && (
                            <div className="mt-4">
                                <FormDialog
                                    trigger={t('Comment and sign')}
                                    icon="PencilSimple"
                                    title={t('Sign the review')}
                                    subtitle={t(
                                        'Your signature shows that you read and discussed the review. Write in the comment if you disagree.',
                                    )}
                                    fields={[
                                        {
                                            name: 'employee_comment',
                                            label: 'Your comment',
                                            type: 'textarea',
                                        },
                                        signatureField,
                                    ]}
                                    action={`${base}/${r.id}/sign`}
                                    submit="Sign"
                                />
                            </div>
                        )}
                        {canReview && r.status === 'draft' && (
                            <div className="mt-4 flex flex-wrap gap-1.5">
                                <FormDialog
                                    trigger={t('Edit')}
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    title={t('Edit review')}
                                    fields={reviewFields}
                                    initial={{
                                        period: r.period,
                                        rating: r.rating,
                                        achievements: r.achievements,
                                        improvements: r.improvements,
                                        goals: r.goals,
                                    }}
                                    action={`${base}/${r.id}`}
                                    method="put"
                                    wide
                                />
                                <ActionButton
                                    href={`${base}/${r.id}/share`}
                                    icon="PaperPlaneTilt"
                                    variant="primary"
                                    confirm={t(
                                        'Share this review with the employee? It cannot be changed afterwards.',
                                    )}
                                >
                                    {t('Share')}
                                </ActionButton>
                                <ActionButton
                                    href={`${base}/${r.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t('Delete this draft?')}
                                />
                            </div>
                        )}
                    </article>
                ))}
            </div>
        </>
    );
}

function Lists({ employee, steps, open }: Props) {
    const base = `/office/people/${employee.id}/steps`;
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true, onError: showErrors });
    const lists = [
        { kind: 'joining', title: 'Joining the company', icon: 'SignIn' },
        { kind: 'leaving', title: 'Leaving the company', icon: 'SignOut' },
    ] as const;

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            {lists.map(({ kind, title, icon }) => {
                const items = steps.filter((s) => s.kind === kind);
                const done = items.filter((s) => s.done_at).length;

                return (
                    <Panel
                        key={kind}
                        title={t(title)}
                        icon={icon}
                        actions={
                            items.length > 0 && (
                                <span className="flex items-center gap-3">
                                    <span className="text-xs text-(--o-muted)">
                                        {done} / {items.length}
                                    </span>
                                    <FormDialog
                                        icon="Plus"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Add step')}
                                        title={t('Add step')}
                                        fields={[
                                            {
                                                name: 'title',
                                                label: 'What has to be done',
                                                required: true,
                                            },
                                        ]}
                                        extra={{ kind }}
                                        action={base}
                                    />
                                </span>
                            )
                        }
                    >
                        {kind === 'leaving' && open && items.length > 0 && (
                            <p className="mb-3 rounded-xl bg-(--o-tint) p-3 text-xs">
                                {t(
                                    'Still open: :equipment items of equipment, :loans loans, :tasks tasks.',
                                    open,
                                )}
                            </p>
                        )}
                        {items.length === 0 ? (
                            <ActionButton
                                href={`${base}/start`}
                                data={{ kind }}
                                icon="ListChecks"
                            >
                                {t('Start the list')}
                            </ActionButton>
                        ) : (
                            <ul className="divide-y divide-(--o-border)">
                                {items.map((s) => (
                                    <li
                                        key={s.id}
                                        className="flex items-center justify-between gap-3 py-2.5"
                                    >
                                        <label className="flex min-w-0 cursor-pointer items-start gap-2.5">
                                            <input
                                                type="checkbox"
                                                className="mt-0.5 size-4 accent-(--o-primary)"
                                                checked={!!s.done_at}
                                                onChange={() =>
                                                    post(
                                                        `${base}/${s.id}/toggle`,
                                                    )
                                                }
                                            />
                                            <span>
                                                {s.title}
                                                {s.done_at && (
                                                    <span className="block text-xs text-(--o-muted)">
                                                        {s.doer?.name} ·{' '}
                                                        {formatDate(s.done_at)}
                                                    </span>
                                                )}
                                            </span>
                                        </label>
                                        <ActionButton
                                            href={`${base}/${s.id}`}
                                            method="delete"
                                            icon="X"
                                            title={t('Remove step')}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                );
            })}
        </div>
    );
}
