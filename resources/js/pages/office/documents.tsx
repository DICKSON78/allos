import { Link, usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    Empty,
    PageHeader,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, Option, Person } from '@/types/office';

type Folder = {
    id: number;
    name: string;
    roles: string[] | null;
    documents_count?: number;
};

type Props = {
    folders: Folder[];
    folder: Folder | null;
    documents: {
        id: number;
        name: string;
        created_by: number | null;
        creator: Person | null;
        signers_count: number;
        signed_count: number;
        attachments: Attachment[];
    }[];
    toSign: { id: number; document_id: number; document: Option }[];
    roles: string[];
};

export default function Documents({
    folders,
    folder,
    documents,
    roles,
    toSign,
}: Props) {
    const { user, can } = usePage().props.auth;
    const manage = can.includes('documents.manage');
    const folderFields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true },
        {
            name: 'roles',
            label: 'Who can open it',
            type: 'people',
            options: roles.map((r) => ({ id: r, name: t(r) })),
            hint: 'Leave empty for everyone. People who manage documents always have access.',
        },
    ];

    return (
        <>
            <PageHeader
                title={t('Documents')}
                subtitle={t('Shared files, with every earlier version')}
                icon="Folder"
            >
                {manage && (
                    <FormDialog
                        trigger={t('New folder')}
                        icon="Plus"
                        variant="outline"
                        title={t('New folder')}
                        fields={folderFields}
                        action="/office/folders"
                    />
                )}
                {folder && (
                    <FormDialog
                        trigger={t('Upload')}
                        icon="UploadSimple"
                        title={t('Upload to :folder', { folder: folder.name })}
                        fields={[
                            {
                                name: 'file',
                                label: 'File',
                                type: 'file',
                                required: true,
                                hint: 'Up to 20 MB.',
                            },
                            {
                                name: 'name',
                                label: 'Name',
                                hint: 'Leave empty to use the file name.',
                            },
                        ]}
                        action={`/office/folders/${folder.id}/documents`}
                        submit="Upload"
                    />
                )}
            </PageHeader>
            {toSign.length > 0 && (
                <section className="card mb-5 border-(--o-primary)!">
                    <h2 className="mb-2 flex items-center gap-2 font-semibold">
                        <Icon name="PencilSimple" size={18} />
                        {t('Waiting for your signature')}
                    </h2>
                    <ul className="space-y-1.5">
                        {toSign.map((s) => (
                            <li key={s.id}>
                                <Link
                                    href={`/office/documents/${s.document_id}`}
                                    className="text-(--o-primary-dark) hover:underline"
                                >
                                    {s.document.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-[260px_1fr]">
                <nav className="card p-3!" aria-label={t('Folders')}>
                    {folders.length === 0 && (
                        <Empty icon="Folder" message={t('No folders yet.')} />
                    )}
                    {folders.map((f) => (
                        <Link
                            key={f.id}
                            href={`/office/documents?folder=${f.id}`}
                            aria-current={
                                f.id === folder?.id ? 'page' : undefined
                            }
                            className={cn(
                                'flex items-center gap-2.5 rounded-xl px-3 py-2.5',
                                f.id === folder?.id
                                    ? 'bg-(--o-primary-light) font-semibold text-(--o-primary-dark)'
                                    : 'hover:bg-(--o-tint)',
                            )}
                        >
                            <Icon
                                name={
                                    f.id === folder?.id
                                        ? 'FolderOpen'
                                        : 'Folder'
                                }
                                size={20}
                                className="text-(--o-primary)"
                            />
                            <span className="min-w-0 flex-1 truncate">
                                {f.name}
                            </span>
                            {f.roles && (
                                <Icon
                                    name="LockSimple"
                                    label={t('Restricted')}
                                />
                            )}
                            <span className="text-xs text-(--o-muted)">
                                {f.documents_count}
                            </span>
                        </Link>
                    ))}
                </nav>
                <div className="min-w-0">
                    {!folder ? (
                        <div className="card">
                            <Empty
                                icon="FolderOpen"
                                message={t('Choose a folder to see its files.')}
                            />
                        </div>
                    ) : (
                        <>
                            {manage && (
                                <div className="mb-3 flex gap-1.5">
                                    <FormDialog
                                        trigger={t('Edit folder')}
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        title={t('Edit folder')}
                                        fields={folderFields}
                                        initial={{
                                            name: folder.name,
                                            roles: folder.roles ?? [],
                                        }}
                                        action={`/office/folders/${folder.id}`}
                                        method="put"
                                    />
                                    {documents.length === 0 && (
                                        <ActionButton
                                            href={`/office/folders/${folder.id}`}
                                            method="delete"
                                            icon="Trash"
                                            confirm={t(
                                                'Delete this empty folder?',
                                            )}
                                        >
                                            {t('Delete folder')}
                                        </ActionButton>
                                    )}
                                </div>
                            )}
                            <DataTable
                                key={folder.id}
                                rows={documents}
                                empty={t('This folder is empty.')}
                                icon="FileText"
                                columns={[
                                    {
                                        label: 'Document',
                                        cell: (d) => (
                                            <>
                                                <Link
                                                    href={`/office/documents/${d.id}`}
                                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                                >
                                                    {d.name}
                                                </Link>
                                                <details className="mt-1 text-xs text-(--o-muted)">
                                                    <summary className="cursor-pointer">
                                                        {d.attachments
                                                            .length === 1
                                                            ? t('1 version')
                                                            : t(':n versions', {
                                                                  n: d
                                                                      .attachments
                                                                      .length,
                                                              })}
                                                    </summary>
                                                    <ul className="mt-1.5 space-y-1">
                                                        {d.attachments.map(
                                                            (a) => (
                                                                <li key={a.id}>
                                                                    <a
                                                                        href={`/office/attachments/${a.id}?download=1`}
                                                                        className="hover:text-(--o-primary)"
                                                                    >
                                                                        v
                                                                        {
                                                                            a.version
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {a.name}{' '}
                                                                        ·{' '}
                                                                        {
                                                                            a
                                                                                .user
                                                                                ?.name
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {formatDateTime(
                                                                            a.created_at,
                                                                        )}
                                                                    </a>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </details>
                                            </>
                                        ),
                                    },
                                    {
                                        label: 'Signed',
                                        cell: (d) =>
                                            d.signers_count
                                                ? `${d.signed_count} / ${d.signers_count}`
                                                : '–',
                                    },
                                    {
                                        label: 'Added by',
                                        cell: (d) => d.creator?.name ?? '–',
                                    },
                                    {
                                        label: 'Changed',
                                        cell: (d) =>
                                            formatDateTime(
                                                d.attachments[0]?.created_at,
                                            ),
                                    },
                                    {
                                        label: 'Actions',
                                        className: 'text-right',
                                        cell: (d) => (
                                            <span className="inline-flex gap-1.5">
                                                {d.attachments[0] && (
                                                    <a
                                                        href={`/office/attachments/${d.attachments[0].id}?download=1`}
                                                        className="btn-outline btn-xs"
                                                        aria-label={t(
                                                            'Download :name',
                                                            { name: d.name },
                                                        )}
                                                    >
                                                        <Icon
                                                            name="DownloadSimple"
                                                            size={14}
                                                        />
                                                    </a>
                                                )}
                                                <FormDialog
                                                    icon="UploadSimple"
                                                    small
                                                    variant="outline"
                                                    triggerTitle={t(
                                                        'Upload new version',
                                                    )}
                                                    title={t(
                                                        'New version of :name',
                                                        { name: d.name },
                                                    )}
                                                    fields={[
                                                        {
                                                            name: 'file',
                                                            label: 'File',
                                                            type: 'file',
                                                            required: true,
                                                        },
                                                    ]}
                                                    action={`/office/documents/${d.id}/versions`}
                                                    submit="Upload"
                                                />
                                                {(manage ||
                                                    d.created_by ===
                                                        user.id) && (
                                                    <ActionButton
                                                        href={`/office/documents/${d.id}`}
                                                        method="delete"
                                                        icon="Trash"
                                                        title={t('Delete')}
                                                        confirm={t(
                                                            'Delete this document and all its versions?',
                                                        )}
                                                    />
                                                )}
                                            </span>
                                        ),
                                    },
                                ]}
                            />
                        </>
                    )}
                </div>
            </div>
        </>
    );
}
