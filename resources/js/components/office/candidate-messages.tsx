import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent } from 'react';
import { FileLinks, Panel } from '@/components/office/ui';
import { formatDateTime } from '@/lib/format';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Attachment, Person } from '@/types/office';

export type CandidateMessage = { id: number; from_office: boolean; body: string; user: Person | null; created_at: string; read_at: string | null; attachments: Attachment[] };

/** The candidate reads and answers this in the applicant portal. */
export function CandidateMessages({ messages, name, url }: { messages: CandidateMessage[]; name: string; url: string }) {
    const form = useForm<{ body: string; file: File | null }>({ body: '', file: null });
    const list = useRef<HTMLOListElement>(null);
    const picker = useRef<HTMLInputElement>(null);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${url}/messages`, { preserveScroll: true, onSuccess: () => { form.reset(); picker.current!.value = ''; } });
    };

    useEffect(() => {
        list.current?.scrollTo({ top: list.current.scrollHeight });
    }, [messages.length]);

    return (
        <Panel title={t('Messages')} icon="ChatsCircle">
            {messages.length > 0 && (
                <ol ref={list} className="mb-4 grid max-h-96 gap-2.5 overflow-y-auto">
                    {messages.map((m) => (
                        <li key={m.id} className={cn('max-w-[85%] rounded-2xl px-3.5 py-2.5', m.from_office ? 'justify-self-end bg-(--o-primary) text-white' : 'justify-self-start bg-(--o-tint)')}>
                            <p className="break-words whitespace-pre-line">{m.body}</p>
                            {m.attachments.length > 0 && <p className={cn('mt-1.5', m.from_office && '[&_a]:text-white')}><FileLinks files={m.attachments} /></p>}
                            <p className={cn('mt-1 text-xs', m.from_office ? 'text-white/80' : 'text-(--o-muted)')}>
                                {[m.from_office ? m.user?.name : name, formatDateTime(m.created_at), m.from_office && m.read_at && t('Read')].filter(Boolean).join(' · ')}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
            <form onSubmit={submit}>
                <textarea className="form-textarea" rows={2} required maxLength={5000} aria-label={t('New message')} placeholder={t('The candidate reads this in the applicant portal')} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                <div className="mt-2 flex flex-wrap items-center gap-3">
                    <button type="submit" className="btn-primary btn-xs" disabled={form.processing || !form.data.body.trim()}>{t('Send')}</button>
                    <input ref={picker} type="file" aria-label={t('Add file')} className="max-w-full text-xs" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                </div>
                {(form.errors.body || form.errors.file) && <p role="alert" className="mt-1 text-xs text-(--o-danger)">{form.errors.body ?? form.errors.file}</p>}
            </form>
        </Panel>
    );
}
