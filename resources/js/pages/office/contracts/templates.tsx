import { ContractNav } from '@/components/office/contracts';
import { named } from '@/components/office/finance';
import { FormDialog } from '@/components/office/form';
import type { FieldDef } from '@/components/office/form';
import { ActionButton, DataTable, PageHeader, Status } from '@/components/office/ui';
import { formatDate } from '@/lib/format';
import { label, t } from '@/lib/i18n';

type Template = { id: number; name: string; type: string; body: string; reviewed: boolean; updated_at: string };

export default function ContractTemplates({ templates, types }: { templates: Template[]; types: string[] }) {
    const fields: FieldDef[] = [
        { name: 'name', label: 'Name', required: true, half: true },
        { name: 'type', label: 'Type', type: 'select', options: named(types), half: true },
        { name: 'body', label: 'Text', type: 'textarea', rows: 18, required: true, hint: ':client, :company, :value, :starts_on and :ends_on are filled in for each contract. Write [in brackets] what somebody has to add.' },
        { name: 'reviewed', label: 'A lawyer has read this text', type: 'checkbox' },
    ];

    return (
        <>
            <PageHeader title={t('Contract templates')} subtitle={t('Texts to start from. Let a lawyer read each one before you use it.')} icon="FileText">
                <FormDialog trigger={t('New template')} icon="Plus" wide title={t('New template')} fields={fields} action="/office/contract-templates" />
            </PageHeader>
            <ContractNav />
            <DataTable
                rows={templates}
                empty={t('No templates yet.')}
                icon="FileText"
                columns={[
                    { label: 'Name', cell: (x) => <span className="font-medium">{x.name}</span> },
                    { label: 'Type', cell: (x) => label(x.type) },
                    { label: 'Lawyer', cell: (x) => <Status value={x.reviewed ? 'checked' : 'not_checked'} /> },
                    { label: 'Changed', cell: (x) => formatDate(x.updated_at) },
                    {
                        label: 'Actions',
                        className: 'text-right',
                        cell: (x) => (
                            <span className="inline-flex gap-1.5">
                                <FormDialog icon="PencilSimple" small variant="outline" triggerTitle={t('Edit')} wide title={t('Edit template')} fields={fields} initial={{ name: x.name, type: x.type, body: x.body, reviewed: x.reviewed }} action={`/office/contract-templates/${x.id}`} method="put" />
                                <ActionButton href={`/office/contract-templates/${x.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Delete this template? Contracts made from it stay.')} />
                            </span>
                        ),
                    },
                ]}
            />
        </>
    );
}
