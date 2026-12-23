import { usePage, usePoll } from '@inertiajs/react';
import { DialogForm } from '@/components/office/form';
import type { FormValues } from '@/components/office/form';
import { SystemNav, fileSize } from '@/components/office/system';
import { ActionButton, DataTable, PageHeader, Pagination, Panel, Status } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/office';

type Backup = {
    id: number;
    name: string;
    status: string;
    size: number;
    tables: number;
    error: string | null;
    copies: string[];
    copy_error: string | null;
    created_at: string;
    checked_at: string | null;
    check_passed: boolean | null;
    check_note: string | null;
    user: { name: string } | null;
};
type Settings = FormValues & { has_password: boolean; has_s3_secret: boolean };

export default function Backups({ backups, settings, path }: { backups: Paginated<Backup>; settings: Settings; path: string }) {
    const { errors } = usePage().props;
    usePoll(8000, { only: ['backups'] });

    return (
        <>
            <PageHeader title={t('Backups')} subtitle={t('Copies of the database and all files')} icon="HardDrives">
                <ActionButton href="/office/system/backups" icon="HardDrives" variant="primary">{t('Back up now')}</ActionButton>
            </PageHeader>
            <SystemNav />
            {errors.backup && <p role="alert" className="mb-4 text-(--o-danger)">{errors.backup}</p>}
            <DataTable
                rows={backups.data}
                icon="HardDrives"
                empty={t('No backup yet.')}
                columns={[
                    {
                        label: 'Made',
                        cell: (b) => (
                            <>
                                <span className="font-medium">{formatDateTime(b.created_at)}</span>
                                <span className="block text-xs text-(--o-muted)">{b.user ? b.user.name : t('By itself')}</span>
                            </>
                        ),
                    },
                    {
                        label: 'Status',
                        cell: (b) => (
                            <>
                                <Status value={b.status} />
                                {b.error && <span className="mt-1 block max-w-xs text-xs text-(--o-danger)">{b.error}</span>}
                            </>
                        ),
                    },
                    { label: 'Size', cell: (b) => (b.size ? fileSize(b.size) : '–') },
                    {
                        label: 'Second place',
                        cell: (b) => (
                            <>
                                {b.copies.length ? b.copies.join(', ') : t('None')}
                                {b.copy_error && <span className="mt-1 block max-w-xs text-xs text-(--o-danger)">{b.copy_error}</span>}
                            </>
                        ),
                    },
                    {
                        label: 'Restore test',
                        cell: (b) =>
                            b.checked_at ? (
                                <>
                                    <Status value={b.check_passed ? 'passed' : 'failed'} />
                                    <span className="mt-1 block max-w-xs text-xs text-(--o-muted)">{b.check_note}</span>
                                </>
                            ) : (
                                t('Not tested')
                            ),
                    },
                    {
                        label: 'Actions',
                        cell: (b) => (
                            <div className="flex justify-end gap-2">
                                {b.status === 'done' && (
                                    <>
                                        <ActionButton href={`/office/system/backups/${b.id}/check`} icon="ShieldCheck">{t('Test')}</ActionButton>
                                        {settings.has_password && (
                                            <a href={`/office/system/backups/${b.id}/download`} className="btn-outline">{t('Download')}</a>
                                        )}
                                    </>
                                )}
                                {b.status !== 'running' && <ActionButton href={`/office/system/backups/${b.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this backup, also in the second place?')} />}
                            </div>
                        ),
                    },
                ]}
            />
            <Pagination page={backups} />
            <div className="mt-5 grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('Settings')} icon="GearSix">
                    <DialogForm
                        key={`${settings.has_password}-${settings.has_s3_secret}`}
                        fields={[
                            { name: 'backup_time', label: 'Every day at', type: 'time', required: true, hint: 'If the computer is off then, the backup is made when it starts.' },
                            { name: 'backup_keep_days', label: 'Keep all copies for (days)', type: 'number', min: '1', required: true, half: true },
                            { name: 'backup_keep_months', label: 'Then one a month for (months)', type: 'number', min: '0', required: true, half: true },
                            { name: 'backup_password', label: 'Backup password', type: 'password', hint: settings.has_password ? 'Saved. Leave empty to keep it. Copies made before a change still need the old one.' : 'At least 12 characters. Copies that leave this computer are encrypted with it. Write it down in a safe place away from this computer: without it nobody can open them.' },
                            { name: 'backup_folder', label: 'Second place: a folder', placeholder: '/media/office/backup-disk', hint: 'A disk or network folder that is connected to this computer.' },
                            { name: 'backup_s3_bucket', label: 'Second place: storage service, bucket', hint: 'Any service that works like Amazon S3, for example Cloudflare R2, Backblaze B2 or Wasabi.' },
                            { name: 'backup_s3_endpoint', label: 'Address of the service', type: 'url', placeholder: 'https://', half: true, hint: 'Empty for Amazon.' },
                            { name: 'backup_s3_region', label: 'Region', half: true },
                            { name: 'backup_s3_key', label: 'Access key', half: true },
                            { name: 'backup_s3_secret', label: 'Secret key', type: 'password', half: true, hint: settings.has_s3_secret ? 'Saved. Leave empty to keep it.' : undefined },
                        ]}
                        initial={settings}
                        action="/office/system/backups/settings"
                        method="put"
                        onDone={() => {}}
                    />
                </Panel>
                <Panel title={t('If something is lost')} icon="Lifebuoy">
                    <ol className="list-decimal space-y-2 pl-5">
                        <li>{t('Install the program on a computer and start its database.')}</li>
                        <li>
                            {t('Bring the copy back with one of these commands:')}
                            <code className="mt-1 block rounded-lg bg-(--o-tint) p-2 text-xs wrap-anywhere">php artisan office:restore {path}/2026-01-31_020000</code>
                            <code className="mt-1 block rounded-lg bg-(--o-tint) p-2 text-xs wrap-anywhere">php artisan office:restore allos-2026-01-31_020000.allosbackup</code>
                        </li>
                        <li>{t('The second kind asks for the backup password, and also brings back the settings file with the keys.')}</li>
                        <li>{t('The data from before the restore is saved first, so a mistake can be undone.')}</li>
                    </ol>
                    <p className="mt-4 text-(--o-muted)">{t('Every Monday the newest copy is restored into an empty database to see that it works. You get a message if it does not.')}</p>
                </Panel>
            </div>
        </>
    );
}
