import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { Modal } from '@/components/office/ui';
import { t } from '@/lib/i18n';

export type Question = { text: string; kind: string; required: boolean; options: string[] };

export const questionKinds: Record<string, string> = { short: 'Short answer', long: 'Long answer', yes_no: 'Yes or no', choice: 'One of several' };

export function QuestionEditor({ questions, kinds, action }: { questions: Question[]; kinds: string[]; action: string }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button type="button" className="btn-outline btn-xs" onClick={() => setOpen(true)}><Icon name="PencilSimple" size={14} /> {t('Edit questions')}</button>
            <Modal open={open} onClose={() => setOpen(false)} title={t('Questions for applicants')} subtitle={t('They are asked with every application. Answers that you have already keep their question.')} wide>
                <Editor {...{ questions, kinds, action }} onDone={() => setOpen(false)} />
            </Modal>
        </>
    );
}

function Editor({ questions, kinds, action, onDone }: { questions: Question[]; kinds: string[]; action: string; onDone: () => void }) {
    const form = useForm({ questions: questions.map((q) => ({ ...q, options: q.options.join('\n') })) });
    const errors = form.errors as Record<string, string | undefined>;
    const rows = form.data.questions;
    const set = (i: number, change: Partial<(typeof rows)[number]>) => form.setData('questions', rows.map((r, n) => (n === i ? { ...r, ...change } : r)));
    const swap = (i: number) => form.setData('questions', rows.map((r, n) => (n === i ? rows[i - 1] : n === i - 1 ? rows[i] : r)));
    const send = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ questions: d.questions.map((q) => ({ ...q, options: q.kind === 'choice' ? q.options.split('\n').map((o) => o.trim()).filter(Boolean) : [] })) }));
        form.put(action, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={send}>
            {rows.length === 0 && <p className="mb-4 text-(--o-muted)">{t('No questions yet. Applicants send their profile, a message and a CV.')}</p>}
            <ol className="grid gap-4">
                {rows.map((q, i) => {
                    const error = Object.entries(errors).find(([k]) => k.startsWith(`questions.${i}.`))?.[1];

                    return (
                        <li key={i} className="rounded-2xl border border-(--o-border) p-4">
                            <div className="grid gap-3 sm:grid-cols-[1fr_180px]">
                                <label className="min-w-0"><span className="form-label block">{t('Question :n', { n: i + 1 })}</span><input className="form-input" required maxLength={300} value={q.text} onChange={(e) => set(i, { text: e.target.value })} /></label>
                                <label><span className="form-label block">{t('Answer')}</span><select className="form-select" value={q.kind} onChange={(e) => set(i, { kind: e.target.value })}>{kinds.map((k) => <option key={k} value={k}>{t(questionKinds[k] ?? k)}</option>)}</select></label>
                                {q.kind === 'choice' && <label className="sm:col-span-2"><span className="form-label block">{t('Choices, one on each line')}</span><textarea className="form-textarea" rows={3} required value={q.options} onChange={(e) => set(i, { options: e.target.value })} /></label>}
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <label className="mr-auto flex items-center gap-2.5 text-sm"><input type="checkbox" className="size-4 accent-(--o-primary)" checked={q.required} onChange={(e) => set(i, { required: e.target.checked })} /> {t('Must be answered')}</label>
                                {i > 0 && <button type="button" className="btn-outline btn-xs" title={t('Move up')} aria-label={t('Move up')} onClick={() => swap(i)}><Icon name="CaretUp" size={14} /></button>}
                                <button type="button" className="btn-outline btn-xs" title={t('Remove')} aria-label={t('Remove')} onClick={() => form.setData('questions', rows.filter((_, n) => n !== i))}><Icon name="Trash" size={14} /></button>
                            </div>
                            {error && <p role="alert" className="mt-2 text-xs text-(--o-danger)">{error}</p>}
                        </li>
                    );
                })}
            </ol>
            {rows.length < 15 && <button type="button" className="btn-outline btn-xs mt-4" onClick={() => form.setData('questions', [...rows, { text: '', kind: 'short', required: false, options: '' }])}><Icon name="Plus" size={14} /> {t('Add a question')}</button>}
            <div className="modal-footer"><button type="submit" className="btn-primary" disabled={form.processing}>{form.processing ? t('Saving…') : t('Save')}</button></div>
        </form>
    );
}
