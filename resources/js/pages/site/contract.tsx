import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { SignaturePad } from '@/components/office/signature';
import { Container } from '@/components/site/ui';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';

type Props = {
    token: string;
    contract: {
        number: string;
        title: string;
        client: string;
        status: string;
        decided_name: string | null;
        decided_at: string | null;
        /** Missing once the contract was withdrawn. */
        text?: string;
        type?: string;
        currency?: string;
        value?: number;
        starts_on?: string;
        ends_on?: string | null;
        answer_by?: string | null;
        approver?: string | null;
    };
};

/** What the client sees. The address is secret, so search engines are kept out. */
export default function PublicContract({ contract: c, token }: Props) {
    const facts = [
        ['Value', c.value && c.currency && `${formatMoney(c.value, c.currency)}${c.type === 'retainer' ? ' a month' : ''}`],
        ['First day', c.starts_on && formatDate(c.starts_on)],
        ['Last day', c.ends_on && formatDate(c.ends_on)],
        ['Signed for us by', c.approver],
    ].filter(([, v]) => v) as [string, string][];

    return (
        <>
            <Head title={`Contract ${c.number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Container className="max-w-4xl py-14 lg:py-20">
                <p className="text-body">Contract {c.number} for {c.client}</p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight text-balance text-brand sm:text-4xl">{c.title}</h1>
                {c.status !== 'withdrawn' && (
                    <>
                        <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-body">
                            {c.status === 'sent' && <span>Please sign by {formatDate(c.answer_by)}</span>}
                            <a href={`/contract/${token}/pdf`} className="inline-flex items-center gap-1.5 font-medium text-brand hover:underline"><Icon name="DownloadSimple" size={18} /> Download PDF</a>
                        </div>
                        <dl className="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                            {facts.map(([k, v]) => (
                                <div key={k} className="flex flex-wrap justify-between gap-x-6 gap-y-1 py-4">
                                    <dt className="text-body">{k}</dt>
                                    <dd className="font-medium break-words">{v}</dd>
                                </div>
                            ))}
                        </dl>
                        <div className="mt-10 leading-relaxed break-words whitespace-pre-line">{c.text}</div>
                    </>
                )}
                <div className="mt-12 rounded-3xl bg-ice p-6 sm:p-9">
                    {c.status === 'sent' ? (
                        <Answer token={token} client={c.client} />
                    ) : (
                        <p className="text-lg font-medium">
                            {c.status === 'signed' && `Signed by ${c.decided_name} on ${formatDateTime(c.decided_at)}. Download the PDF to keep a copy.`}
                            {c.status === 'declined' && `Declined by ${c.decided_name} on ${formatDateTime(c.decided_at)}.`}
                            {c.status === 'late' && 'The time to sign this contract has passed. Contact us if you still want to sign it.'}
                            {c.status === 'withdrawn' && 'This contract is no longer open. Contact us if you have questions.'}
                        </p>
                    )}
                </div>
            </Container>
        </>
    );
}

function Answer({ token, client }: { token: string; client: string }) {
    const [declining, setDeclining] = useState(false);
    const form = useForm({ name: '', position: '', authorized: false, signature: '', note: '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/contract/${token}/${declining ? 'decline' : 'accept'}`, { preserveScroll: true });
    };
    const field = 'mt-1.5 w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 outline-none focus:border-brand';
    const problem = (name: string) => errors[name] && <span role="alert" className="mt-1 block text-sm text-red-700">{errors[name]}</span>;

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-5">
            <h2 className="text-xl font-semibold">{declining ? 'Decline this contract' : 'Sign this contract'}</h2>
            <label className="block">
                <span className="font-medium">Your full name</span>
                <input required maxLength={255} autoComplete="name" className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                {problem('name')}
            </label>
            {declining ? (
                <label className="block">
                    <span className="font-medium">What should we change? (optional)</span>
                    <textarea rows={4} maxLength={1000} className={field} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </label>
            ) : (
                <>
                    <label className="block">
                        <span className="font-medium">Your position</span>
                        <input required maxLength={255} autoComplete="organization-title" className={field} value={form.data.position} onChange={(e) => form.setData('position', e.target.value)} />
                        {problem('position')}
                    </label>
                    <div>
                        <p className="mb-1.5 font-medium">Your signature</p>
                        <SignaturePad value={form.data.signature} onChange={(v) => form.setData('signature', v)} label="Your signature" name={form.data.name} />
                        {problem('signature')}
                    </div>
                    <label className="flex items-start gap-3">
                        <input type="checkbox" required className="mt-1 size-4 accent-brand" checked={form.data.authorized} onChange={(e) => form.setData('authorized', e.target.checked)} />
                        <span>I have read the contract and may sign it for {client}.{problem('authorized')}</span>
                    </label>
                </>
            )}
            {problem('decision')}
            <div className="flex flex-wrap items-center gap-5">
                <button type="submit" disabled={form.processing} className="rounded-full bg-brand px-7 py-3 font-medium text-white hover:opacity-90 disabled:opacity-60">{declining ? 'Send answer' : 'Sign contract'}</button>
                <button type="button" className="font-medium text-brand hover:underline" onClick={() => setDeclining(!declining)}>{declining ? 'Go back' : 'Decline'}</button>
            </div>
        </form>
    );
}
