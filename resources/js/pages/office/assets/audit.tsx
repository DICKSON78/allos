import { AssetNav } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    PageHeader,
    Status,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Item = {
    id: number;
    result: string | null;
    note: string | null;
    checked_at: string | null;
    checker: Person | null;
    asset: {
        id: number;
        tag: string;
        name: string;
        location: Option | null;
        current_assignment: { user: Person } | null;
    };
};

export default function Audit({
    audit,
}: {
    audit: {
        id: number;
        name: string;
        closed_at: string | null;
        location: Option | null;
        items: Item[];
    };
}) {
    const url = `/office/asset-audits/${audit.id}`;
    const left = audit.items.filter((i) => !i.result).length;

    return (
        <>
            <PageHeader
                title={audit.name}
                subtitle={`${audit.location?.name ?? t('Everywhere')} · ${t(':n left to check', { n: left })}`}
                icon="ListChecks"
                back="/office/asset-audits"
            >
                {!audit.closed_at && (
                    <>
                        <ActionButton
                            href={url}
                            method="delete"
                            icon="Trash"
                            title={t('Delete')}
                            confirm={t('Delete this audit?')}
                        />
                        {left === 0 && (
                            <ActionButton
                                href={`${url}/close`}
                                icon="Check"
                                confirm={t(
                                    'Close the audit? Missing assets become lost, and damaged ones are reported for repair.',
                                )}
                            >
                                {t('Close the audit')}
                            </ActionButton>
                        )}
                    </>
                )}
            </PageHeader>
            <AssetNav />
            <DataTable
                rows={audit.items}
                empty={t('Nothing to check.')}
                columns={[
                    {
                        label: 'Asset',
                        cell: (i) => (
                            <>
                                <span className="font-medium">
                                    {i.asset.name}
                                </span>
                                <p className="text-xs text-(--o-muted)">
                                    {i.asset.tag}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Should be with',
                        cell: (i) =>
                            i.asset.current_assignment?.user.name ??
                            i.asset.location?.name ??
                            '–',
                    },
                    {
                        label: 'Result',
                        cell: (i) =>
                            i.result ? (
                                <>
                                    <Status value={i.result} />
                                    <p className="mt-1 text-xs text-(--o-muted)">
                                        {i.checker?.name},{' '}
                                        {formatDateTime(i.checked_at)}
                                        {i.note && ` · ${i.note}`}
                                    </p>
                                </>
                            ) : (
                                '–'
                            ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (i) =>
                            !audit.closed_at && (
                                <span className="inline-flex gap-1.5">
                                    <ActionButton
                                        href={`${url}/items/${i.id}`}
                                        method="put"
                                        data={{ result: 'found' }}
                                        icon="Check"
                                        variant="primary"
                                    >
                                        {t('Found')}
                                    </ActionButton>
                                    <FormDialog
                                        trigger={t('Damaged')}
                                        small
                                        variant="outline"
                                        title={t('Damaged')}
                                        fields={[
                                            {
                                                name: 'note',
                                                label: 'What is wrong?',
                                            },
                                        ]}
                                        extra={{ result: 'damaged' }}
                                        action={`${url}/items/${i.id}`}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={`${url}/items/${i.id}`}
                                        method="put"
                                        data={{ result: 'missing' }}
                                        icon="X"
                                    >
                                        {t('Missing')}
                                    </ActionButton>
                                </span>
                            ),
                    },
                ]}
            />
        </>
    );
}
