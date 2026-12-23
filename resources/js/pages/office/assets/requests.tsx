import { Link, usePage } from '@inertiajs/react';
import { AssetNav, requestFields } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import {
    ActionButton,
    DataTable,
    DecideButtons,
    Decision,
    PageHeader,
    Pagination,
    Status,
} from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { Approval, ApprovalStep, Option, Paginated, Person } from '@/types/office';

type Item = {
    id: number;
    user_id: number;
    user: Person;
    category: Option;
    asset_category_id: number;
    asset: { id: number; tag: string; name: string } | null;
    reason: string;
    needed_on: string | null;
    status: string;
    approvals: Approval[];
    approval_steps: ApprovalStep[];
};

export default function Requests({
    requests,
    categories,
}: {
    requests: Paginated<Item>;
    categories: Option[];
}) {
    const { user, can } = usePage().props.auth;
    const manage = can.includes('assets.manage');

    return (
        <>
            <PageHeader
                title={t('Equipment requests')}
                subtitle={t('Ask for a laptop, a chair or anything you work with')}
                icon="Tray"
            >
                {categories.length > 0 && (
                    <FormDialog
                        trigger={t('New request')}
                        icon="Plus"
                        title={t('Ask for equipment')}
                        fields={requestFields(categories)}
                        action="/office/asset-requests"
                        submit="Send request"
                    />
                )}
            </PageHeader>
            <AssetNav />
            <DataTable
                rows={requests.data}
                icon="Tray"
                empty={t('No requests.')}
                columns={[
                    {
                        label: 'Request',
                        cell: (r) => (
                            <>
                                <span className="font-medium">
                                    {r.category.name}
                                </span>
                                <p className="text-xs text-(--o-muted)">
                                    {r.reason}
                                </p>
                            </>
                        ),
                    },
                    { label: 'Employee', cell: (r) => r.user.name },
                    { label: 'Needed by', cell: (r) => formatDate(r.needed_on) },
                    {
                        label: 'Status',
                        cell: (r) => (
                            <>
                                <Status value={r.status} />
                                {r.asset && (
                                    <p className="mt-1 text-xs">
                                        {manage ? (
                                            <Link
                                                href={`/office/assets/${r.asset.id}`}
                                                className="text-(--o-primary-dark) hover:underline"
                                            >
                                                {r.asset.tag} {r.asset.name}
                                            </Link>
                                        ) : (
                                            `${r.asset.tag} ${r.asset.name}`
                                        )}
                                    </p>
                                )}
                                <Decision approvals={r.approvals} steps={r.approval_steps} />
                            </>
                        ),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (r) =>
                            r.status === 'pending' ? (
                                r.user_id === user.id ? (
                                    <span className="inline-flex gap-1.5">
                                        <FormDialog
                                            icon="PencilSimple"
                                            small
                                            variant="outline"
                                            triggerTitle={t('Edit')}
                                            title={t('Edit request')}
                                            fields={requestFields(categories)}
                                            initial={{
                                                asset_category_id:
                                                    r.asset_category_id,
                                                reason: r.reason,
                                                needed_on: r.needed_on,
                                            }}
                                            action={`/office/asset-requests/${r.id}`}
                                            method="put"
                                        />
                                        <ActionButton
                                            href={`/office/asset-requests/${r.id}/cancel`}
                                            icon="X"
                                        >
                                            {t('Cancel')}
                                        </ActionButton>
                                    </span>
                                ) : (
                                    manage && (
                                        <DecideButtons item={`equipment:${r.id}`}
                                            href={`/office/asset-requests/${r.id}/decide`}
                                        />
                                    )
                                )
                            ) : (
                                r.status === 'approved' &&
                                manage && (
                                    <Link
                                        href={`/office/assets?status=available&category=${r.asset_category_id}`}
                                        className="btn-outline btn-xs"
                                    >
                                        {t('Choose one to give')}
                                    </Link>
                                )
                            ),
                    },
                ]}
            />
            <Pagination page={requests} />
        </>
    );
}
