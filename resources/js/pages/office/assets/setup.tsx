import { AssetNav } from '@/components/office/assets';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, PageHeader, Panel } from '@/components/office/ui';
import type { IconName } from '@/components/icon';
import { t } from '@/lib/i18n';

type Row = { id: number; name: string; assets_count: number } & Record<
    string,
    string | number | null
>;

const categoryFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, placeholder: 'Computers' },
    {
        name: 'life_months',
        label: 'Useful life in months',
        type: 'number',
        min: '1',
        hint: 'The price is spread over this time. Leave empty for things that keep their value, such as land.',
    },
];
const locationFields: FieldDef[] = [
    { name: 'name', label: 'Name', required: true, placeholder: '4th floor' },
    { name: 'note', label: 'Note' },
];

export default function Setup({
    categories,
    locations,
}: {
    categories: Row[];
    locations: Row[];
}) {
    return (
        <>
            <PageHeader
                title={t('Categories and locations')}
                subtitle={t('How assets are grouped, and where they are kept')}
                icon="Tag"
            />
            <AssetNav />
            <div className="grid items-start gap-5 xl:grid-cols-2">
                <List
                    title="Categories"
                    icon="Tag"
                    rows={categories}
                    fields={categoryFields}
                    url="/office/asset-categories"
                    detail={(r) =>
                        r.life_months
                            ? t('Loses its value over :n months', {
                                  n: r.life_months,
                              })
                            : t('Keeps its value')
                    }
                />
                <List
                    title="Locations"
                    icon="MapPin"
                    rows={locations}
                    fields={locationFields}
                    url="/office/locations"
                    detail={(r) => String(r.note ?? '')}
                />
            </div>
        </>
    );
}

function List({
    title,
    icon,
    rows,
    fields,
    url,
    detail,
}: {
    title: string;
    icon: IconName;
    rows: Row[];
    fields: FieldDef[];
    url: string;
    detail: (row: Row) => string;
}) {
    return (
        <Panel
            title={t(title)}
            icon={icon}
            actions={
                <FormDialog
                    trigger={t('Add')}
                    icon="Plus"
                    small
                    title={t('Add')}
                    fields={fields}
                    action={url}
                />
            }
        >
            {rows.length === 0 && (
                <p className="text-(--o-muted)">{t('None yet.')}</p>
            )}
            <ul className="divide-y divide-(--o-border)">
                {rows.map((r) => (
                    <li key={r.id} className="flex items-center gap-2 py-2.5">
                        <span className="min-w-0 flex-1">
                            <span className="font-medium">{r.name}</span>
                            <span className="block text-xs text-(--o-muted)">
                                {[
                                    t('Assets: :n', { n: r.assets_count }),
                                    detail(r),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </span>
                        <FormDialog
                            icon="PencilSimple"
                            small
                            variant="outline"
                            triggerTitle={t('Edit')}
                            title={r.name}
                            fields={fields}
                            initial={r}
                            action={`${url}/${r.id}`}
                            method="put"
                        />
                        <ActionButton
                            href={`${url}/${r.id}`}
                            method="delete"
                            icon="Trash"
                            title={t('Remove')}
                            confirm={t('Remove :name?', { name: r.name })}
                        />
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
