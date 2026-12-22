import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Status,
} from '@/components/office/ui';
import { formatDate, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Vacancy = {
    id: number;
    title: string;
    slug: string;
    department: string | null;
    location: string;
    type: string;
    summary: string | null;
    body: string;
    closes_on: string | null;
    published_at: string | null;
    applications_count: number;
};

export default function Vacancies({
    vacancies,
    types,
}: {
    vacancies: Vacancy[];
    types: string[];
}) {
    const fields: FieldDef[] = [
        { name: 'title', label: 'Job title', required: true },
        { name: 'location', label: 'Location', required: true, half: true },
        { name: 'department', label: 'Department', half: true },
        {
            name: 'type',
            label: 'Type',
            type: 'select',
            half: true,
            options: types.map((x) => ({ id: x, name: label(x) })),
        },
        {
            name: 'closes_on',
            label: 'Closing date',
            type: 'date',
            half: true,
            hint: 'The advert leaves the website after this day.',
        },
        { name: 'summary', label: 'Summary', type: 'textarea', rows: 2 },
        {
            name: 'body',
            label: 'Duties and requirements',
            type: 'textarea',
            rows: 12,
            required: true,
        },
        { name: 'published', label: 'Show on the website', type: 'checkbox' },
    ];
    const state = (v: Vacancy) =>
        !v.published_at
            ? 'draft'
            : v.closes_on && v.closes_on < isoDate()
              ? 'closed'
              : 'published';

    return (
        <>
            <PageHeader
                title={t('Careers')}
                subtitle={t('Job adverts on the public website')}
                icon="Briefcase"
            >
                <FormDialog
                    trigger={t('New advert')}
                    icon="Plus"
                    title={t('New job advert')}
                    fields={fields}
                    initial={{ location: 'Dar es Salaam' }}
                    action="/office/vacancies"
                    wide
                />
            </PageHeader>
            <DataTable
                rows={vacancies}
                empty={t('No job adverts yet.')}
                icon="Briefcase"
                columns={[
                    {
                        label: 'Job title',
                        cell: (v) =>
                            v.published_at ? (
                                <a
                                    href={`/careers/${v.slug}`}
                                    target="_blank"
                                    rel="noopener"
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {v.title}
                                </a>
                            ) : (
                                <span className="font-medium">{v.title}</span>
                            ),
                    },
                    { label: 'Type', cell: (v) => label(v.type) },
                    { label: 'Location', cell: (v) => v.location },
                    { label: 'Closing date', cell: (v) => formatDate(v.closes_on) },
                    {
                        label: 'Applications',
                        cell: (v) => (
                            <Link
                                href={`/office/vacancies/${v.id}/applications`}
                                className="btn-outline btn-xs"
                            >
                                <Icon name="Users" size={14} />
                                {v.applications_count}
                            </Link>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (v) => <Status value={state(v)} />,
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (v) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit job advert')}
                                    fields={fields}
                                    initial={{
                                        title: v.title,
                                        location: v.location,
                                        department: v.department,
                                        type: v.type,
                                        closes_on: v.closes_on,
                                        summary: v.summary,
                                        body: v.body,
                                        published: !!v.published_at,
                                    }}
                                    action={`/office/vacancies/${v.id}`}
                                    method="put"
                                    wide
                                />
                                <ActionButton
                                    href={`/office/vacancies/${v.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t('Delete this job advert and its applications?')}
                                />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
