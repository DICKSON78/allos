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
import type { Person } from '@/types/office';

type Post = {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body: string;
    published_at: string | null;
    author: Person;
};

const fields: FieldDef[] = [
    { name: 'title', label: 'Title', required: true },
    {
        name: 'excerpt',
        label: 'Summary',
        type: 'textarea',
        rows: 2,
        hint: 'Shown in the list and in search results. Up to 300 characters.',
    },
    {
        name: 'body',
        label: 'Text',
        type: 'textarea',
        rows: 14,
        required: true,
    },
    {
        name: 'published',
        label: 'Show on the website',
        type: 'checkbox',
    },
];

export default function Posts({ posts }: { posts: Post[] }) {
    return (
        <>
            <PageHeader
                title={t('Website articles')}
                subtitle={t('The Insights page of the public website')}
                icon="Article"
            >
                <FormDialog
                    trigger={t('New article')}
                    icon="Plus"
                    title={t('New article')}
                    fields={fields}
                    action="/office/posts"
                    wide
                />
            </PageHeader>
            <DataTable
                rows={posts}
                empty={t('No articles yet.')}
                icon="Article"
                columns={[
                    {
                        label: 'Title',
                        cell: (p) =>
                            p.published_at ? (
                                <a
                                    href={`/insights/${p.slug}`}
                                    target="_blank"
                                    rel="noopener"
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    {p.title}
                                </a>
                            ) : (
                                <span className="font-medium">{p.title}</span>
                            ),
                    },
                    { label: 'Author', cell: (p) => p.author.name },
                    {
                        label: 'Published',
                        cell: (p) =>
                            p.published_at ? (
                                formatDate(p.published_at)
                            ) : (
                                <Status value="draft" />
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
                                    title={t('Edit article')}
                                    fields={fields}
                                    initial={{
                                        title: p.title,
                                        excerpt: p.excerpt,
                                        body: p.body,
                                        published: !!p.published_at,
                                    }}
                                    action={`/office/posts/${p.id}`}
                                    method="put"
                                    wide
                                />
                                <ActionButton
                                    href={`/office/posts/${p.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Delete')}
                                    confirm={t('Delete this article?')}
                                />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
