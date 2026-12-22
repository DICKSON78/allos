import { useState } from 'react';
import { AssetNav } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { money, tzs } from '@/components/office/payroll-nav';
import {
    ActionButton,
    DataTable,
    Modal,
    PageHeader,
    StatTile,
} from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type { Option, Person } from '@/types/office';

type Item = {
    id: number;
    name: string;
    unit: string;
    location_id: number | null;
    location: Option | null;
    quantity: number;
    minimum: number;
    unit_cost: number;
    movements: {
        id: number;
        kind: string;
        change: number;
        balance: number;
        user: Person | null;
        recorder: Person;
        note: string | null;
        created_at: string;
    }[];
};

export default function Stock({
    items,
    locations,
    users,
}: {
    items: Item[];
    locations: Option[];
    users: Option[];
}) {
    const fields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true, placeholder: 'Paper A4' },
        {
            name: 'unit',
            label: 'Counted in',
            required: true,
            half: true,
            placeholder: 'ream',
        },
        {
            name: 'minimum',
            label: 'Warn when this many are left',
            type: 'number',
            min: '0',
            required: true,
            half: true,
        },
        { name: 'unit_cost', label: 'Price for one (TZS)', half: true },
        {
            name: 'location_id',
            label: 'Kept at',
            type: 'select',
            half: true,
            options: locations,
            none: 'Not set',
        },
    ];
    const quantity: FieldDef = {
        name: 'quantity',
        label: 'How many',
        type: 'number',
        min: '0',
        required: true,
    };
    const note: FieldDef = { name: 'note', label: 'Note' };
    const low = items.filter((i) => i.quantity <= i.minimum).length;

    return (
        <>
            <PageHeader
                title={t('Stock')}
                subtitle={t('Things that are used up: paper, toner, cables')}
                icon="Package"
            >
                <FormDialog
                    trigger={t('Add item')}
                    icon="Plus"
                    title={t('Add item')}
                    fields={fields}
                    initial={{ minimum: 0 }}
                    action="/office/stock"
                />
            </PageHeader>
            <AssetNav />
            <div className="mb-5 grid gap-4 sm:grid-cols-3">
                <StatTile
                    name={t('Items')}
                    value={items.length}
                    icon="Package"
                />
                <StatTile
                    name={t('Running low')}
                    value={low}
                    icon="WarningCircle"
                />
                <StatTile
                    name={t('Worth')}
                    value={tzs(
                        items.reduce((s, i) => s + i.quantity * i.unit_cost, 0),
                    )}
                    icon="Coins"
                />
            </div>
            <DataTable
                rows={items}
                icon="Package"
                empty={t('Nothing in stock yet.')}
                columns={[
                    {
                        label: 'Item',
                        cell: (i) => (
                            <>
                                <span className="font-medium">{i.name}</span>
                                <p className="text-xs text-(--o-muted)">
                                    {i.location?.name}
                                </p>
                            </>
                        ),
                    },
                    {
                        label: 'Left',
                        cell: (i) => (
                            <>
                                {i.quantity} {i.unit}{' '}
                                {i.quantity <= i.minimum && (
                                    <span className="badge badge-warning">
                                        {t('Low')}
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        label: 'Worth',
                        className: money,
                        cell: (i) => tzs(i.quantity * i.unit_cost),
                    },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (i) => {
                            const url = `/office/stock/${i.id}`;
                            const move = (
                                kind: string,
                                title: string,
                                more: FieldDef[] = [],
                                initial = {},
                            ) => (
                                <FormDialog
                                    trigger={t(title)}
                                    small
                                    variant="outline"
                                    title={`${t(title)}: ${i.name}`}
                                    fields={[quantity, ...more, note]}
                                    initial={initial}
                                    extra={{ kind }}
                                    action={`${url}/move`}
                                />
                            );

                            return (
                                <span className="inline-flex flex-wrap justify-end gap-1.5">
                                    {move('received', 'Received')}
                                    {move('given', 'Give out', [
                                        {
                                            name: 'user_id',
                                            label: 'To',
                                            type: 'select',
                                            options: users,
                                        },
                                    ])}
                                    {move('counted', 'Count', [], {
                                        quantity: i.quantity,
                                    })}
                                    <History item={i} />
                                    <FormDialog
                                        icon="PencilSimple"
                                        small
                                        variant="outline"
                                        triggerTitle={t('Edit')}
                                        title={t('Edit item')}
                                        fields={fields}
                                        initial={{
                                            name: i.name,
                                            unit: i.unit,
                                            minimum: i.minimum,
                                            unit_cost: i.unit_cost,
                                            location_id: i.location_id,
                                        }}
                                        action={url}
                                        method="put"
                                    />
                                    <ActionButton
                                        href={url}
                                        method="delete"
                                        icon="Trash"
                                        title={t('Remove')}
                                        confirm={t(
                                            'Remove this item and its history?',
                                        )}
                                    />
                                </span>
                            );
                        },
                    },
                ]}
            />
        </>
    );
}

function History({ item }: { item: Item }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                className="btn-outline btn-xs"
                onClick={() => setOpen(true)}
            >
                {t('History')}
            </button>
            <Modal open={open} onClose={() => setOpen(false)} title={item.name}>
                {item.movements.length === 0 && (
                    <p className="text-(--o-muted)">{t('None yet.')}</p>
                )}
                <ul className="divide-y divide-(--o-border)">
                    {item.movements.map((m) => (
                        <li key={m.id} className="flex gap-3 py-2.5">
                            <span className="min-w-0 flex-1">
                                {label(m.kind)}
                                {m.user && `: ${m.user.name}`}
                                <span className="block text-xs text-(--o-muted)">
                                    {formatDateTime(m.created_at)},{' '}
                                    {m.recorder.name}
                                    {m.note && ` · ${m.note}`}
                                </span>
                            </span>
                            <span className="text-right tabular-nums">
                                {m.change > 0 && '+'}
                                {m.change}
                                <span className="block text-xs text-(--o-muted)">
                                    {t(':n left', { n: m.balance })}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            </Modal>
        </>
    );
}
