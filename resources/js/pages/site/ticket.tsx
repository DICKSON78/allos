import { Head, router, useForm, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { Labelled, SiteFiles, siteField } from '@/components/site/request';
import { Container } from '@/components/site/ui';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';

type Props = {
    token: string;
    accept: string;
    ticket: { number: string; subject: string; name: string; kind: string; status: string; rating: number | null; created_at: string; resolved_at: string | null };
    messages: { id: number; from_client: boolean; name: string; body: string; created_at: string; files: { id: number; name: string }[] }[];
};

const states: Record<string, [string, string]> = {
    received: ['Received', 'We have your request. Somebody from our team will take it soon.'],
    in_progress: ['In progress', 'We are working on it.'],
    waiting_for_you: ['Waiting for you', 'We need your answer to go on.'],
    resolved: ['Solved', 'We think that this is solved. If it is not, write to us below and we go on.'],
    closed: ['Closed', 'This request is finished. If the problem comes back, write to us below.'],
};

/** The secret page of one request. */
export default function PublicTicket({ ticket: k, messages, token, accept }: Props) {
    const url = `/ticket/${token}`;
    const done = k.status === 'resolved' || k.status === 'closed';
    const steps = ['received', 'in_progress', 'resolved'];
    const at = k.status === 'received' ? 0 : done ? 2 : 1;

    usePoll(30000, { only: ['ticket', 'messages'] });

    return (
        <>
            <Head title={`Request ${k.number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Container className="max-w-4xl py-14 lg:py-20">
                <p className="text-body">Request {k.number}, {formatDate(k.created_at)}</p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight text-balance break-words text-brand sm:text-4xl">{k.subject}</h1>
                <ol className="mt-8 grid grid-cols-3 gap-2" aria-label="Progress">
                    {steps.map((s, i) => (
                        <li key={s} aria-current={i === at ? 'step' : undefined}>
                            <span className={cn('block h-1.5 rounded-full', i <= at ? 'bg-cyan-brand' : 'bg-slate-200')} />
                            <span className={cn('mt-2 block text-sm', i === at ? 'font-semibold text-ink' : 'text-body')}>{states[i === 1 && k.status === 'waiting_for_you' ? k.status : i === 2 && k.status === 'closed' ? 'closed' : s][0]}</span>
                        </li>
                    ))}
                </ol>
                <p className="mt-5 text-lg">{states[k.status]?.[1]}</p>
                {done && <Rating key={k.rating ?? 0} url={url} rating={k.rating} />}

                <ol className="mt-10 grid gap-5">
                    {messages.map((m) => (
                        <li key={m.id} className={cn('max-w-[90%] min-w-0 rounded-3xl px-5 py-4 sm:px-6', m.from_client ? 'justify-self-end bg-brand text-white' : 'justify-self-start bg-ice')}>
                            <p className={cn('text-sm', m.from_client ? 'text-white/80' : 'text-body')}>{m.name}, {formatDateTime(m.created_at)}</p>
                            <p className="mt-1.5 leading-relaxed break-words whitespace-pre-line">{m.body}</p>
                            {m.files.length > 0 && (
                                <ul className="mt-3 grid gap-1.5">
                                    {m.files.map((f) => <li key={f.id}><a href={`${url}/files/${f.id}`} target="_blank" rel="noopener" className="inline-flex max-w-full items-center gap-2 font-medium underline"><Icon name="Paperclip" /> <span className="truncate">{f.name}</span></a></li>)}
                                </ul>
                            )}
                        </li>
                    ))}
                </ol>
                <Answer url={url} accept={accept} done={done} />
            </Container>
        </>
    );
}

function Answer({ url, accept, done }: { url: string; accept: string; done: boolean }) {
    const form = useForm<{ body: string; files: File[] }>({ body: '', files: [] });
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${url}/messages`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="mt-10 grid gap-5 rounded-3xl border border-[#e2e8f0] p-6 sm:p-8">
            <Labelled label={done ? 'Is it not solved?' : 'Write to us'} error={errors.body}>{(id) => <textarea id={id} required rows={5} maxLength={10000} className={siteField} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />}</Labelled>
            <SiteFiles files={form.data.files} onChange={(f) => form.setData('files', f)} accept={accept} errors={errors} />
            <div className="flex flex-wrap items-center gap-5">
                <button type="submit" disabled={form.processing || !form.data.body.trim()} className="rounded-xl bg-brand px-7 py-3.5 font-semibold text-white transition hover:bg-[#232d78] disabled:opacity-60">{form.processing ? 'Sending…' : done ? 'Open it again' : 'Send'}</button>
                {!done && <button type="button" className="inline-flex items-center gap-2 font-medium text-brand hover:underline" onClick={() => router.post(`${url}/solved`, {}, { preserveScroll: true })}><Icon name="CheckCircle" size={20} /> It is solved, thank you</button>}
            </div>
        </form>
    );
}

function Rating({ url, rating }: { url: string; rating: number | null }) {
    const form = useForm({ rating: rating ?? 0, note: '' });
    const [over, setOver] = useState(0);
    const shown = over || form.data.rating;

    if (rating) {
        return <p className="mt-6 flex flex-wrap items-center gap-3 rounded-3xl bg-ice px-6 py-5 font-medium">Thank you for your answer. <span className="inline-flex text-cyan-brand" role="img" aria-label={`${rating} of 5 stars`}>{[1, 2, 3, 4, 5].map((n) => <Icon key={n} name="Star" size={22} weight={n <= rating ? 'fill' : 'regular'} />)}</span></p>;
    }

    return (
        <form className="mt-6 rounded-3xl bg-ice p-6 sm:p-8" onSubmit={(e) => { e.preventDefault(); form.post(`${url}/rating`, { preserveScroll: true }); }}>
            <fieldset>
                <legend className="text-lg font-semibold">How did we do?</legend>
                <div className="mt-3 flex gap-1 text-cyan-brand" onMouseLeave={() => setOver(0)}>
                    {[1, 2, 3, 4, 5].map((n) => (
                        <label key={n} className="cursor-pointer rounded-lg p-1 has-focus-visible:ring-2 has-focus-visible:ring-cyan-brand" onMouseEnter={() => setOver(n)}>
                            <input type="radio" name="rating" value={n} className="sr-only" checked={form.data.rating === n} onChange={() => form.setData('rating', n)} aria-label={`${n} of 5 stars`} />
                            <Icon name="Star" size={34} weight={n <= shown ? 'fill' : 'regular'} />
                        </label>
                    ))}
                </div>
            </fieldset>
            {form.data.rating > 0 && (
                <>
                    <label className="mt-4 block"><span className="font-medium">Do you want to say more? (optional)</span><textarea rows={3} maxLength={1000} className={siteField} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></label>
                    <button type="submit" disabled={form.processing} className="mt-4 rounded-xl bg-brand px-6 py-3 font-semibold text-white hover:bg-[#232d78] disabled:opacity-60">Send</button>
                </>
            )}
            {Object.values(form.errors).map((e) => <p key={e} role="alert" className="mt-2 text-sm text-red-700">{e}</p>)}
        </form>
    );
}
