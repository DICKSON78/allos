import { usePage } from '@inertiajs/react';
import { Icon } from '@/components/icon';
import { signatureField } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Panel,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment, Option, Person } from '@/types/office';

type Signer = {
    id: number;
    user_id: number;
    user: Person & { job_title: string | null };
    version: number;
    signed_at: string | null;
    signatures: SignatureData[];
};

type Props = {
    document: {
        id: number;
        name: string;
        folder_id: number;
        creator: Person | null;
        attachments: Attachment[];
        signers: Signer[];
    };
    folder: Option;
    folders: Option[];
    users: Option[];
    canManage: boolean;
};

export default function DocumentPage({
    document: doc,
    folder,
    folders,
    users,
    canManage,
}: Props) {
    const { user } = usePage().props.auth;
    const mine = doc.signers.find((s) => s.user_id === user.id && !s.signed_at);
    const toRead = doc.attachments.find((a) => a.version === mine?.version);

    return (
        <>
            <PageHeader
                title={doc.name}
                subtitle={folder.name}
                icon="FileText"
                back={`/office/documents?folder=${folder.id}`}
            >
                {canManage && (
                    <>
                        <FormDialog
                            trigger={t('Rename or move')}
                            icon="PencilSimple"
                            variant="outline"
                            title={t('Edit document')}
                            fields={[
                                {
                                    name: 'name',
                                    label: 'Name',
                                    required: true,
                                },
                                {
                                    name: 'folder_id',
                                    label: 'Folder',
                                    type: 'select',
                                    options: folders,
                                },
                            ]}
                            initial={{
                                name: doc.name,
                                folder_id: doc.folder_id,
                            }}
                            action={`/office/documents/${doc.id}`}
                            method="put"
                        />
                        <FormDialog
                            trigger={t('Ask for signatures')}
                            icon="PaperPlaneTilt"
                            title={t('Ask for signatures')}
                            subtitle={t(
                                'People sign the newest version and get a notification.',
                            )}
                            fields={[
                                {
                                    name: 'everybody',
                                    label: 'Everybody who can open this folder',
                                    type: 'checkbox',
                                },
                                {
                                    name: 'user_ids',
                                    label: 'Or choose people',
                                    type: 'people',
                                    options: users,
                                },
                            ]}
                            action={`/office/documents/${doc.id}/signers`}
                            submit="Send"
                        />
                    </>
                )}
            </PageHeader>
            {mine && (
                <section className="card mb-5 flex flex-wrap items-center justify-between gap-4 border-(--o-primary)!">
                    <p>
                        <strong className="block">
                            {t('Your signature is needed')}
                        </strong>
                        {t(
                            'Read version :n first. Your signature belongs to that version only.',
                            { n: mine.version },
                        )}
                    </p>
                    <span className="flex flex-wrap gap-2">
                        {toRead && (
                            <a
                                href={`/office/attachments/${toRead.id}`}
                                target="_blank"
                                rel="noopener"
                                className="btn-outline"
                            >
                                <Icon name="Eye" size={16} /> {t('Read')}
                            </a>
                        )}
                        <FormDialog
                            trigger={t('Sign')}
                            icon="PencilSimple"
                            title={t('Sign :name', { name: doc.name })}
                            subtitle={t(
                                'By signing you confirm that you read this document and agree with it.',
                            )}
                            fields={[signatureField]}
                            action={`/office/documents/${doc.id}/sign`}
                            submit="Sign"
                        />
                    </span>
                </section>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-[1fr_1.4fr]">
                <Panel title={t('Versions')} icon="Stack">
                    <ul className="divide-y divide-(--o-border)">
                        {doc.attachments.map((a) => (
                            <li key={a.id} className="py-3">
                                <a
                                    href={`/office/attachments/${a.id}?download=1`}
                                    className="font-medium text-(--o-primary-dark) hover:underline"
                                >
                                    v{a.version} · {a.name}
                                </a>
                                <p className="text-xs text-(--o-muted)">
                                    {a.user?.name} ·{' '}
                                    {formatDateTime(a.created_at)}
                                </p>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <div className="min-w-0">
                    {canManage && doc.signers.length > 0 && (
                        <div className="mb-3 text-right">
                            <a
                                href={`/office/documents/${doc.id}/signatures`}
                                className="btn-outline btn-xs"
                            >
                                <Icon name="DownloadSimple" size={14} />{' '}
                                {t('Signature sheet (PDF)')}
                            </a>
                        </div>
                    )}
                    <DataTable
                        rows={doc.signers}
                        empty={t('Nobody was asked to sign this.')}
                        icon="PencilSimple"
                        columns={[
                            {
                                label: 'Name',
                                cell: (s) => (
                                    <>
                                        <span className="font-medium">
                                            {s.user.name}
                                        </span>
                                        <p className="text-xs text-(--o-muted)">
                                            {s.user.job_title}
                                        </p>
                                    </>
                                ),
                            },
                            { label: 'Version', cell: (s) => `v${s.version}` },
                            {
                                label: 'Signature',
                                cell: (s) =>
                                    s.signed_at ? (
                                        <div className="w-36">
                                            <SignatureView
                                                signature={s.signatures[0]}
                                            />
                                        </div>
                                    ) : (
                                        <span className="badge badge-warning">
                                            {t('Not signed yet')}
                                        </span>
                                    ),
                            },
                            {
                                label: 'Actions',
                                className: 'text-right',
                                cell: (s) =>
                                    canManage &&
                                    !s.signed_at && (
                                        <ActionButton
                                            href={`/office/documents/${doc.id}/signers/${s.id}`}
                                            method="delete"
                                            icon="X"
                                            title={t('Withdraw request')}
                                        />
                                    ),
                            },
                        ]}
                    />
                </div>
            </div>
        </>
    );
}
