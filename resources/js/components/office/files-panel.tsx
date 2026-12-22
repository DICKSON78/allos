import { FormDialog } from '@/components/office/form';
import { ActionButton, Empty, FileLinks, Panel } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Attachment } from '@/types/office';

/** Files of one record, with adding and removing under the same address. */
export function FilesPanel({
    files,
    action,
}: {
    files: Attachment[];
    action: string;
}) {
    return (
        <Panel
            title={t('Files')}
            icon="Paperclip"
            actions={
                <FormDialog
                    trigger={t('Add')}
                    icon="Plus"
                    small
                    variant="outline"
                    title={t('Add file')}
                    fields={[
                        {
                            name: 'file',
                            label: 'File',
                            type: 'file',
                            required: true,
                            hint: 'Up to 20 MB.',
                        },
                    ]}
                    action={action}
                />
            }
        >
            {files.length === 0 && (
                <Empty icon="Paperclip" message={t('No files yet.')} />
            )}
            <ul className="divide-y divide-(--o-border)">
                {files.map((f) => (
                    <li
                        key={f.id}
                        className="flex items-center justify-between gap-3 py-2.5"
                    >
                        <span className="min-w-0">
                            <FileLinks files={[f]} />
                            <span className="block text-xs text-(--o-muted)">
                                {[f.user?.name, formatDate(f.created_at)]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </span>
                        <ActionButton
                            href={`${action}/${f.id}`}
                            method="delete"
                            icon="Trash"
                            title={t('Remove file')}
                            confirm={t('Remove :name?', { name: f.name })}
                        />
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
