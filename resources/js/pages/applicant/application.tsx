import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { InterviewCard, OfferCard } from '@/components/applicant/application';
import type { Interview, Offer, Summary } from '@/components/applicant/application';
import { Button, Card, Field, Note, Pill } from '@/components/applicant/ui';
import { Icon } from '@/components/icon';
import { useCompany } from '@/hooks/use-company';
import { formatDate, formatDateTime } from '@/lib/format';
import { label } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type File_ = { id: number; name: string };
type Message = { id: number; from_office: boolean; body: string; created_at: string; read_at: string | null; files: File_[] };
type Answer = { question: string; kind: string; answer: string };
type Props = {
    application: Summary & { message: string | null; answers: Answer[]; cv: File_ | null };
    stages: string[];
    interviews: Interview[];
    offers: Offer[];
    messages: Message[];
    canWithdraw: boolean;
};

const words: Record<string, string> = {
    applied: 'We have your application. We will write to you when somebody has read it.',
    under_review: 'We are reading your application.',
    interview: 'We would like to talk with you, or already have.',
    offer: 'There is a job offer for you.',
    successful: 'Congratulations. Welcome to the team.',
    not_selected: 'We have decided not to continue with your application this time. Thank you for your interest. You are welcome to apply for other positions.',
    withdrawn: 'This application is withdrawn.',
};

export default function ApplicationPage({ application: a, stages, interviews, offers, messages, canWithdraw }: Props) {
    const at = stages.indexOf(a.status);

    return (
        <>
            <Head title={a.job.title} />
            <Link href="/applicant" className="inline-flex items-center gap-2 font-medium text-body hover:text-brand"><Icon name="ArrowLeft" /> My applications</Link>
            <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-4xl font-bold tracking-tight text-balance text-brand">{a.job.title}</h1>
                    <p className="mt-2 text-body">{a.job.location} · {label(a.job.type)} · Applied {formatDate(a.applied_at)}</p>
                </div>
                <Pill value={a.status} />
            </div>
            <div className="mt-8 grid gap-6">
                <Card>
                    {at >= 0 && (
                        <ol className="mb-6 flex gap-1.5 sm:gap-2.5">
                            {stages.map((s, i) => (
                                <li key={s} aria-current={i === at ? 'step' : undefined} className="min-w-0 flex-1">
                                    <span className={cn('block h-2 rounded-full', i <= at ? 'bg-cyan-brand' : 'bg-[#e2e8f0]')} />
                                    <span className={cn('mt-2.5 block text-sm max-sm:hidden', i === at ? 'font-semibold text-brand' : 'text-body')}>{label(s)}</span>
                                </li>
                            ))}
                        </ol>
                    )}
                    <p className="text-lg leading-relaxed">{words[a.status]}</p>
                </Card>
                {offers.map((o) => <OfferCard key={o.url} offer={o} />)}
                {interviews.map((i) => <InterviewCard key={i.id} interview={i} application={a.id} />)}
                <Messages id={a.id} messages={messages} />
                <Card title="What you sent" icon="FileText">
                    <dl className="grid gap-5">
                        {a.cv && <div><dt className="text-sm text-body">CV</dt><dd className="mt-1"><FileLink file={a.cv} /></dd></div>}
                        {a.message && <div><dt className="text-sm text-body">Why this position?</dt><dd className="mt-1 leading-relaxed break-words whitespace-pre-line">{a.message}</dd></div>}
                        {a.answers.map((x) => <div key={x.question}><dt className="text-sm text-body">{x.question}</dt><dd className="mt-1 leading-relaxed break-words whitespace-pre-line">{x.kind === 'yes_no' ? label(x.answer) : x.answer}</dd></div>)}
                    </dl>
                    {a.job.public && <Link href={`/careers/${a.job.slug}`} className="mt-6 inline-flex items-center gap-2 font-medium text-brand underline">Read the advert</Link>}
                </Card>
                {canWithdraw && <Withdraw id={a.id} />}
                {a.open && !canWithdraw && offers.some((o) => o.status === 'sent') && <Note><p className="flex-1">Do you not want the job any more? Then decline the offer.</p></Note>}
            </div>
        </>
    );
}

const FileLink = ({ file, light }: { file: File_; light?: boolean }) => (
    <a href={`/applicant/files/${file.id}`} target="_blank" rel="noopener" className={cn('inline-flex max-w-full items-center gap-2 font-medium underline', light ? 'text-white' : 'text-brand')}>
        <Icon name="Paperclip" className="shrink-0" /> <span className="truncate">{file.name}</span>
    </a>
);

function Messages({ id, messages }: { id: number; messages: Message[] }) {
    const company = useCompany();
    const form = useForm<{ body: string; file: File | null }>({ body: '', file: null });
    const list = useRef<HTMLOListElement>(null);
    const picker = useRef<HTMLInputElement>(null);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/applicant/applications/${id}/messages`, { preserveScroll: true, onSuccess: () => { form.reset(); picker.current!.value = ''; } });
    };

    useEffect(() => {
        list.current?.scrollTo({ top: list.current.scrollHeight });
    }, [messages.length]);

    return (
        <Card title="Messages" icon="ChatsCircle">
            {messages.length === 0 && <p className="mb-5 text-body">Do you have a question about this application? Write to us here.</p>}
            {messages.length > 0 && (
                <ol ref={list} data-lenis-prevent className="mb-5 grid max-h-[28rem] gap-3 overflow-y-auto">
                    {messages.map((m) => (
                        <li key={m.id} className={cn('max-w-[85%] rounded-2xl px-4 py-3', m.from_office ? 'justify-self-start bg-ice' : 'justify-self-end bg-brand text-white')}>
                            <p className="leading-relaxed break-words whitespace-pre-line">{m.body}</p>
                            {m.files.map((f) => <p key={f.id} className="mt-2"><FileLink file={f} light={!m.from_office} /></p>)}
                            <p className={cn('mt-1.5 text-xs', m.from_office ? 'text-body' : 'text-white/75')}>{m.from_office ? company.name : 'You'}, {formatDateTime(m.created_at)}{!m.from_office && m.read_at && ' · Read'}</p>
                        </li>
                    ))}
                </ol>
            )}
            <form onSubmit={submit} className="grid gap-3">
                <Field as="textarea" rows={3} maxLength={5000} required label="Your message" value={form.data.body} onChange={(v) => form.setData('body', v)} error={form.errors.body} />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <input ref={picker} type="file" aria-label="Add a file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} className="max-w-full text-sm text-body file:mr-3 file:rounded-lg file:border-0 file:bg-ice file:px-4 file:py-2.5 file:font-medium file:text-brand" />
                    <Button type="submit" small disabled={form.processing || !form.data.body.trim()}><Icon name="PaperPlaneTilt" /> Send</Button>
                </div>
                {form.errors.file && <p role="alert" className="text-sm text-red-600">{form.errors.file}</p>}
            </form>
        </Card>
    );
}

function Withdraw({ id }: { id: number }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ note: '' });

    if (!open) {
        return <button type="button" className="justify-self-start font-medium text-body underline hover:text-red-700" onClick={() => setOpen(true)}>Withdraw this application</button>;
    }

    return (
        <Card title="Withdraw this application?">
            <p className="mb-5 leading-relaxed text-body">Interviews that are planned will be cancelled, and you cannot apply for this position again.</p>
            <Field as="textarea" rows={2} maxLength={1000} label="Would you like to tell us why?" value={form.data.note} onChange={(v) => form.setData('note', v)} error={form.errors.note ?? (form.errors as Record<string, string>).status} />
            <div className="mt-4 flex flex-wrap gap-2.5">
                <Button small variant="danger" disabled={form.processing} onClick={() => form.post(`/applicant/applications/${id}/withdraw`, { preserveScroll: true })}>Yes, withdraw</Button>
                <Button small variant="outline" onClick={() => setOpen(false)}>Keep it</Button>
            </div>
        </Card>
    );
}
