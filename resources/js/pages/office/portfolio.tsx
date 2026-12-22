import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Status,
} from '@/components/office/ui';
import { t } from '@/lib/i18n';

type Project = {
    id: number;
    title: string;
    slug: string;
    client: string | null;
    category: string | null;
    summary: string;
    body: string | null;
    technologies: string[];
    services: string[] | null;
    color: string;
    url: string | null;
    image_url: string | null;
    published_at: string | null;
};

const fieldsFor = (colors: Record<string, string>): FieldDef[] => [
    { name: 'title', label: 'Title', required: true },
    {
        name: 'client',
        label: 'Client',
        half: true,
        hint: 'Shown publicly. Get the client’s permission first.',
    },
    { name: 'category', label: 'Category', half: true },
    {
        name: 'summary',
        label: 'Summary',
        type: 'textarea',
        rows: 2,
        required: true,
        hint: 'Up to 300 characters.',
    },
    { name: 'body', label: 'Full story', type: 'textarea', rows: 9 },
    {
        name: 'technologies',
        label: 'Technologies',
        placeholder: 'Laravel, React, MySQL',
        hint: 'Separate them with commas.',
    },
    {
        name: 'services',
        label: 'What we did',
        placeholder: 'UI/UX Design, Web Application',
        hint: 'Separate them with commas.',
    },
    {
        name: 'color',
        label: 'Card colour',
        type: 'select',
        half: true,
        options: Object.entries(colors).map(([id, name]) => ({
            id,
            name: t(name),
        })),
    },
    {
        name: 'logo',
        label: 'Client logo',
        type: 'file',
        half: true,
        hint: 'A white or light logo works best.',
    },
    { name: 'url', label: 'Link', type: 'url', placeholder: 'https://' },
    {
        name: 'image',
        label: 'Picture',
        type: 'file',
        hint: 'JPG, PNG or WebP up to 5 MB. When editing, leave empty to keep the current one.',
    },
    { name: 'published', label: 'Show on the website', type: 'checkbox' },
];

export default function Portfolio({
    projects,
    colors,
}: {
    projects: Project[];
    colors: Record<string, string>;
}) {
    const fields = fieldsFor(colors);

    return (
        <>
            <PageHeader
                title={t('Website projects')}
                subtitle={t('Finished work shown on the public Projects page')}
                icon="Globe"
            >
                <FormDialog
                    trigger={t('Add project')}
                    icon="Plus"
                    title={t('Add project')}
                    fields={fields}
                    action="/office/portfolio"
                    wide
                />
            </PageHeader>
            <DataTable
                rows={projects}
                empty={t('No projects yet.')}
                icon="Globe"
                columns={[
                    {
                        label: 'Project',
                        cell: (p) => (
                            <span className="flex items-center gap-3">
                                {p.image_url && (
                                    <img
                                        src={p.image_url}
                                        alt=""
                                        className="h-10 w-16 rounded-lg object-cover"
                                    />
                                )}
                                {p.published_at ? (
                                    <a
                                        href={`/projects/${p.slug}`}
                                        target="_blank"
                                        rel="noopener"
                                        className="font-medium text-(--o-primary-dark) hover:underline"
                                    >
                                        {p.title}
                                    </a>
                                ) : (
                                    <span className="font-medium">
                                        {p.title}
                                    </span>
                                )}
                            </span>
                        ),
                    },
                    { label: 'Client', cell: (p) => p.client ?? '–' },
                    { label: 'Category', cell: (p) => p.category ?? '–' },
                    {
                        label: 'Status',
                        cell: (p) => (
                            <Status
                                value={p.published_at ? 'published' : 'draft'}
                            />
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (p) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog
                                    icon="PencilSimple"
                                    small
                                    variant="outline"
                                    triggerTitle={t('Edit')}
                                    title={t('Edit project')}
                                    fields={fields}
                                    initial={{
                                        title: p.title,
                                        client: p.client,
                                        category: p.category,
                                        summary: p.summary,
                                        body: p.body,
                                        technologies: p.technologies.join(', '),
                                        services: (p.services ?? []).join(', '),
                                        color: p.color,
                                        url: p.url,
                                        published: !!p.published_at,
                                    }}
                                    action={`/office/portfolio/${p.id}`}
                                    method="put"
                                    wide
                                />
                                <ActionButton
                                    href={`/office/portfolio/${p.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t(
                                        'Delete this project and its picture?',
                                    )}
                                />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
