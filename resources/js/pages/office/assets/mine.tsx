import { AssetNav } from '@/components/office/assets';
import { signatureField } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import { Empty, PageHeader, Panel } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option } from '@/types/office';

type Assignment = {
    id: number;
    assigned_at: string;
    returned_at: string | null;
    accepted_at: string | null;
    due_back_on: string | null;
    condition_out: string | null;
    note: string | null;
    asset: {
        id: number;
        tag: string;
        name: string;
        model: string | null;
        serial_number: string | null;
        category: Option | null;
    };
    signatures: SignatureData[];
};

export default function MyEquipment({
    assignments,
}: {
    assignments: Assignment[];
}) {
    return (
        <>
            <PageHeader
                title={t('My equipment')}
                subtitle={t('What the company gave you, and what you gave back')}
                icon="Laptop"
            />
            <AssetNav />
            {assignments.length === 0 && (
                <Empty
                    icon="Laptop"
                    message={t(
                        'You have no equipment. Ask for it under Requests.',
                    )}
                />
            )}
            <div className="grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                {assignments.map((x) => (
                    <Panel
                        key={x.id}
                        title={x.asset.name}
                        icon="Laptop"
                        className={x.returned_at ? 'opacity-70' : undefined}
                    >
                        <p className="text-(--o-muted)">
                            {[
                                x.asset.tag,
                                x.asset.category?.name,
                                x.asset.model,
                                x.asset.serial_number,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        <p className="mt-2">
                            {formatDate(x.assigned_at)} –{' '}
                            {x.returned_at
                                ? formatDate(x.returned_at)
                                : t('now')}
                            {x.condition_out &&
                                ` · ${t('Condition')}: ${label(x.condition_out)}`}
                        </p>
                        {x.due_back_on && !x.returned_at && (
                            <p className="mt-1 text-amber-700">
                                {t('Return it by :date', {
                                    date: formatDate(x.due_back_on),
                                })}
                            </p>
                        )}
                        {x.note && <p className="mt-1">{x.note}</p>}
                        <div className="mt-4 border-t border-(--o-border) pt-4">
                            {x.accepted_at ? (
                                <SignatureView
                                    title={t('Your signature')}
                                    signature={x.signatures.find(
                                        (s) => s.purpose === 'received',
                                    )}
                                />
                            ) : (
                                !x.returned_at && (
                                    <FormDialog
                                        trigger={t('Sign that you have it')}
                                        icon="PencilSimple"
                                        title={x.asset.name}
                                        subtitle={t(
                                            'I received this equipment in the condition above. I take care of it and return it when asked or when I leave.',
                                        )}
                                        fields={[signatureField]}
                                        action={`/office/asset-assignments/${x.id}/accept`}
                                        submit="Sign"
                                    />
                                )
                            )}
                        </div>
                        {!x.returned_at && (
                            <div className="mt-4">
                                <FormDialog
                                    trigger={t('Report a problem')}
                                    icon="Warning"
                                    small
                                    variant="outline"
                                    title={t('Report a problem')}
                                    fields={[
                                        {
                                            name: 'description',
                                            label: 'What is wrong?',
                                            required: true,
                                        },
                                    ]}
                                    action={`/office/assets/${x.asset.id}/report`}
                                    submit="Report"
                                />
                            </div>
                        )}
                    </Panel>
                ))}
            </div>
        </>
    );
}
