import { Icon } from '@/components/icon';
import {
    AssetNav,
    assetFields,
    choices,
    jobFields,
} from '@/components/office/assets';
import type { AssetOptions } from '@/components/office/assets';
import { signatureField } from '@/components/office/attendance';
import { FormDialog } from '@/components/office/form';
import { tzs } from '@/components/office/payroll-nav';
import { SignatureView } from '@/components/office/signature';
import type { SignatureData } from '@/components/office/signature';
import {
    ActionButton,
    FileLinks,
    PageHeader,
    Panel,
    Status,
} from '@/components/office/ui';
import { formatDate, formatDateTime, isoDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';
import type {
    Attachment,
    OfficeActivity,
    Option,
    Person,
} from '@/types/office';

type Assignment = {
    id: number;
    user: Person;
    assigned_at: string;
    returned_at: string | null;
    accepted_at: string | null;
    due_back_on: string | null;
    condition_out: string | null;
    condition_in: string | null;
    note: string | null;
    return_note: string | null;
    signatures: SignatureData[];
};

type Asset = {
    id: number;
    tag: string;
    name: string;
    model: string | null;
    serial_number: string | null;
    asset_category_id: number;
    location_id: number | null;
    supplier_id: number | null;
    condition: string;
    purchased_on: string | null;
    warranty_until: string | null;
    cost: number;
    residual_value: number;
    notes: string | null;
    status: string;
    category: (Option & { life_months: number | null }) | null;
    location: Option | null;
    supplier: Option | null;
    book_value: number;
    maintenance_cost: number;
    disposed_on: string | null;
    disposal_method: string | null;
    disposal_amount: number;
    disposal_note: string | null;
    current_assignment: { user: Person } | null;
    assignments: Assignment[];
    maintenances: {
        id: number;
        kind: string;
        description: string;
        status: string;
        planned_on: string | null;
        completed_on: string | null;
        cost: number;
        result: string | null;
        reporter: Person;
        supplier: Option | null;
    }[];
    attachments: Attachment[];
    activities: OfficeActivity[];
};

type Props = AssetOptions & {
    asset: Asset;
    users: Option[];
    requests: { id: number; user_id: number; user: Person; reason: string }[];
};

export default function AssetPage(props: Props) {
    const { asset: a, requests } = props;
    const url = `/office/assets/${a.id}`;
    const gone = a.status === 'disposed';
    const held = a.assignments.some((x) => !x.returned_at);
    const facts: [string, string | null | undefined][] = [
        ['Category', a.category?.name],
        ['Brand and model', a.model],
        ['Serial number', a.serial_number],
        ['Condition', label(a.condition)],
        ['Location', a.location?.name],
        ['With', a.current_assignment?.user.name],
        ['Bought from', a.supplier?.name],
        ['Purchased', formatDate(a.purchased_on)],
        ['Warranty until', formatDate(a.warranty_until)],
        ['Price', tzs(a.cost)],
        ['Worth now', tzs(a.book_value)],
        ['Spent on maintenance', tzs(a.maintenance_cost)],
    ];

    return (
        <>
            <PageHeader
                title={a.name}
                subtitle={a.tag}
                icon="Laptop"
                back="/office/assets"
                badge={<Status value={a.status} />}
            >
                <a href={`/office/assets/labels?asset=${a.id}`} className="btn-outline">
                    <Icon name="Tag" size={16} />
                    {t('Label')}
                </a>
                <FormDialog
                    trigger={t('Edit')}
                    icon="PencilSimple"
                    variant="outline"
                    wide
                    title={t('Edit asset')}
                    fields={assetFields(props)}
                    initial={{
                        tag: a.tag,
                        name: a.name,
                        model: a.model,
                        serial_number: a.serial_number,
                        asset_category_id: a.asset_category_id,
                        location_id: a.location_id,
                        supplier_id: a.supplier_id,
                        condition: a.condition,
                        purchased_on: a.purchased_on,
                        warranty_until: a.warranty_until,
                        cost: a.cost,
                        residual_value: a.residual_value,
                        notes: a.notes,
                    }}
                    action={url}
                    method="put"
                />
                {a.status === 'available' && (
                    <FormDialog
                        trigger={t('Give to somebody')}
                        icon="UserPlus"
                        title={t('Give :name', { name: a.name })}
                        subtitle={t(
                            'The employee gets a message and signs for it.',
                        )}
                        fields={[
                            {
                                name: 'user_id',
                                label: 'Employee',
                                type: 'select',
                                options: props.users,
                            },
                            ...(requests.length
                                ? [
                                      {
                                          name: 'asset_request_id',
                                          label: 'Answers this request',
                                          type: 'select' as const,
                                          none: 'No request',
                                          options: requests.map((r) => ({
                                              id: r.id,
                                              name: `${r.user.name}: ${r.reason}`,
                                          })),
                                      },
                                  ]
                                : []),
                            {
                                name: 'due_back_on',
                                label: 'Must be back on',
                                type: 'date',
                                hint: 'Leave empty when there is no end.',
                            },
                            {
                                name: 'note',
                                label: 'Note',
                                placeholder: t('Charger and bag included'),
                            },
                        ]}
                        action={`${url}/assign`}
                        submit="Give"
                    />
                )}
                {held && !gone && a.status !== 'lost' && (
                    <FormDialog
                        trigger={t('Take back')}
                        icon="ArrowUUpLeft"
                        title={t('Take back :name', { name: a.name })}
                        fields={[
                            {
                                name: 'condition',
                                label: 'Condition now',
                                type: 'select',
                                half: true,
                                options: choices(props.conditions),
                            },
                            {
                                name: 'location_id',
                                label: 'Kept at',
                                type: 'select',
                                half: true,
                                options: props.locations,
                                none: 'Not changed',
                            },
                            { name: 'return_note', label: 'Note' },
                            signatureField,
                        ]}
                        initial={{ condition: a.condition }}
                        action={`${url}/return`}
                        submit="Sign and take back"
                    />
                )}
            </PageHeader>
            <AssetNav />
            {gone && (
                <p className="mb-5 rounded-2xl bg-slate-100 px-4 py-3">
                    {t('Disposed of on :date', {
                        date: formatDate(a.disposed_on),
                    })}
                    : {label(a.disposal_method ?? '')}
                    {a.disposal_amount > 0 && `, ${tzs(a.disposal_amount)}`}
                    {a.disposal_note && `. ${a.disposal_note}`}
                </p>
            )}
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Panel title={t('Details')} icon="Info">
                    <dl className="grid grid-cols-2 gap-4">
                        {facts.map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-xs text-(--o-muted)">
                                    {t(k)}
                                </dt>
                                <dd className="font-medium break-words">
                                    {v || '–'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {a.notes && (
                        <p className="mt-4 whitespace-pre-line">{a.notes}</p>
                    )}
                    <div className="mt-5 flex flex-wrap gap-2 border-t border-(--o-border) pt-4">
                        {!gone && a.status !== 'lost' && (
                            <ActionButton
                                href={`${url}/lost`}
                                icon="Warning"
                                confirm={t('Mark this asset as lost?')}
                            >
                                {t('Lost')}
                            </ActionButton>
                        )}
                        {a.status === 'lost' && (
                            <ActionButton href={`${url}/found`} icon="Check">
                                {t('Found again')}
                            </ActionButton>
                        )}
                        {!gone && (
                            <FormDialog
                                trigger={t('Dispose')}
                                icon="Archive"
                                small
                                variant="outline"
                                title={t('Dispose of :name', { name: a.name })}
                                subtitle={t(
                                    'It leaves the register for good, but its history stays.',
                                )}
                                fields={[
                                    {
                                        name: 'disposal_method',
                                        label: 'How',
                                        type: 'select',
                                        half: true,
                                        options: choices(props.disposals),
                                    },
                                    {
                                        name: 'disposed_on',
                                        label: 'Date',
                                        type: 'date',
                                        required: true,
                                        half: true,
                                        max: isoDate(),
                                    },
                                    {
                                        name: 'disposal_amount',
                                        label: 'Money received (TZS)',
                                    },
                                    { name: 'disposal_note', label: 'Note' },
                                ]}
                                initial={{ disposed_on: isoDate() }}
                                action={`${url}/dispose`}
                                submit="Dispose"
                            />
                        )}
                        {!a.assignments.length && !a.maintenances.length && (
                            <ActionButton
                                href={url}
                                method="delete"
                                icon="Trash"
                                confirm={t(
                                    'Delete this asset? Use this only for a mistake.',
                                )}
                            >
                                {t('Delete')}
                            </ActionButton>
                        )}
                    </div>
                </Panel>
                <Panel title={t('Handovers')} icon="Handshake">
                    {!a.assignments.length && (
                        <p className="text-(--o-muted)">
                            {t('Nobody has had it yet.')}
                        </p>
                    )}
                    <ul className="divide-y divide-(--o-border)">
                        {[...a.assignments].reverse().map((h) => (
                            <li key={h.id} className="py-3">
                                <p className="font-medium">{h.user.name}</p>
                                <p className="text-xs text-(--o-muted)">
                                    {formatDate(h.assigned_at)} –{' '}
                                    {h.returned_at
                                        ? formatDate(h.returned_at)
                                        : t('now')}
                                    {h.due_back_on &&
                                        ` · ${t('due back :date', { date: formatDate(h.due_back_on) })}`}
                                    {h.condition_out &&
                                        ` · ${label(h.condition_out)}`}
                                    {h.condition_in &&
                                        ` → ${label(h.condition_in)}`}
                                </p>
                                {(h.note || h.return_note) && (
                                    <p className="mt-1">
                                        {[h.note, h.return_note]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                )}
                                <div className="mt-2 grid grid-cols-2 gap-4">
                                    <SignatureView
                                        title={t('Received by')}
                                        signature={h.signatures.find(
                                            (s) => s.purpose === 'received',
                                        )}
                                    />
                                    {h.returned_at && (
                                        <SignatureView
                                            title={t('Taken back by')}
                                            signature={h.signatures.find(
                                                (s) => s.purpose === 'returned',
                                            )}
                                        />
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel
                    title={t('Maintenance')}
                    icon="GearSix"
                    actions={
                        !gone && (
                            <FormDialog
                                trigger={t('Add')}
                                icon="Plus"
                                small
                                title={t('Maintenance')}
                                fields={jobFields(props.kinds, props.suppliers)}
                                extra={{ asset_id: a.id }}
                                action="/office/asset-maintenance"
                            />
                        )
                    }
                >
                    {!a.maintenances.length && (
                        <p className="text-(--o-muted)">{t('None yet.')}</p>
                    )}
                    <ul className="divide-y divide-(--o-border)">
                        {a.maintenances.map((m) => (
                            <li
                                key={m.id}
                                className="flex items-start gap-3 py-2.5"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {m.description}
                                    </span>
                                    <span className="block text-xs text-(--o-muted)">
                                        {[
                                            label(m.kind),
                                            m.supplier?.name,
                                            formatDate(
                                                m.completed_on ?? m.planned_on,
                                            ),
                                            m.cost > 0 && tzs(m.cost),
                                            m.result,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <Status value={m.status} />
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel
                    title={t('Files')}
                    icon="Paperclip"
                    actions={
                        <FormDialog
                            trigger={t('Add')}
                            icon="UploadSimple"
                            small
                            title={t('Add a file')}
                            subtitle={t('A photo, receipt or warranty card.')}
                            fields={[
                                {
                                    name: 'file',
                                    label: 'File',
                                    type: 'file',
                                    required: true,
                                },
                            ]}
                            action={`${url}/files`}
                        />
                    }
                >
                    {!a.attachments.length && (
                        <p className="text-(--o-muted)">{t('None yet.')}</p>
                    )}
                    <ul className="divide-y divide-(--o-border)">
                        {a.attachments.map((f) => (
                            <li
                                key={f.id}
                                className="flex items-center justify-between gap-3 py-2"
                            >
                                <FileLinks files={[f]} />
                                <ActionButton
                                    href={`${url}/files/${f.id}`}
                                    method="delete"
                                    icon="Trash"
                                    title={t('Remove')}
                                    confirm={t('Remove this file?')}
                                />
                            </li>
                        ))}
                    </ul>
                </Panel>
                <Panel title={t('History')} icon="Clock" className="xl:col-span-2">
                    <ul className="space-y-2">
                        {[...a.activities].reverse().map((x) => (
                            <li key={x.id}>
                                <strong className="font-medium">
                                    {x.user?.name}
                                </strong>{' '}
                                {x.description}
                                <span className="ml-2 text-xs text-(--o-muted)">
                                    {formatDateTime(x.created_at)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </>
    );
}
