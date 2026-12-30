import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icon';
import { MailTabs, TextEditor } from '@/components/office/mail';
import type { Text } from '@/components/office/mail';
import { SalesNav } from '@/components/office/sales';
import { ActionButton, Empty, Modal, PageHeader } from '@/components/office/ui';
import { t } from '@/lib/i18n';

export default function Templates({ templates }: { templates: Text[] }) {
    const [open, setOpen] = useState<Text | 'new' | null>(null);

    return (
        <>
            <PageHeader title={t('Ready texts')} subtitle={t('What is written often, for emails, sequences and campaigns')} icon="Article">
                <button type="button" className="btn-primary" onClick={() => setOpen('new')}><Icon name="Plus" size={16} /> {t('Add text')}</button>
            </PageHeader>
            <SalesNav />
            <MailTabs />
            {templates.length === 0 && <div className="card"><Empty icon="Article" message={t('No ready texts yet.')} /></div>}
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {templates.map((x) => (
                    <article key={x.id} className="card flex min-w-0 flex-col">
                        <h2 className="font-semibold break-words">{x.name}</h2>
                        <p className="mt-1 text-sm break-words">{x.subject}</p>
                        <p className="mt-2 line-clamp-6 flex-1 text-sm break-words whitespace-pre-line text-(--o-muted)">{x.body}</p>
                        <span className="mt-4 inline-flex gap-1.5">
                            <button type="button" className="btn-outline btn-xs" onClick={() => setOpen(x)}><Icon name="PencilSimple" size={14} /> {t('Edit')}</button>
                            <ActionButton href={`/office/crm/templates/${x.id}`} method="delete" icon="Trash" title={t('Delete')} confirm={t('Remove the text :name?', { name: x.name })} />
                        </span>
                    </article>
                ))}
            </div>
            <Modal wide open={open !== null} onClose={() => setOpen(null)} title={t(open === 'new' ? 'Add text' : 'Edit text')} subtitle={t('Words in braces are filled in for each person. After | stands what is used when we do not know it.')}>
                <Edit key={open === 'new' ? 0 : open?.id} text={open === 'new' ? null : open} onDone={() => setOpen(null)} />
            </Modal>
        </>
    );
}

function Edit({ text, onDone }: { text: Text | null; onDone: () => void }) {
    const form = useForm({ name: text?.name ?? '', subject: text?.subject ?? '', body: text?.body ?? '' });

    return (
        <form
            className="grid gap-4"
            onSubmit={(e) => {
                e.preventDefault();
                form[text ? 'put' : 'post'](`/office/crm/templates${text ? `/${text.id}` : ''}`, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            {(['name', 'subject'] as const).map((k) => (
                <label key={k}>
                    <span className="form-label block">{t(k === 'name' ? 'Name' : 'Subject')} <span className="text-(--o-danger)">*</span></span>
                    <input className="form-input" required maxLength={k === 'name' ? 100 : 200} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} />
                    {form.errors[k] && <span role="alert" className="mt-1 block text-xs text-(--o-danger)">{form.errors[k]}</span>}
                </label>
            ))}
            <TextEditor name="Text" value={form.data.body} onChange={(v) => form.setData('body', v)} error={form.errors.body} />
            <div className="modal-footer mt-0!"><button type="submit" className="btn-primary" disabled={form.processing}>{t('Save')}</button></div>
        </form>
    );
}
