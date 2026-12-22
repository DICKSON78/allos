import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Icon } from '@/components/icon';
import { SignaturePad } from '@/components/office/signature';
import { Container } from '@/components/site/ui';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { label } from '@/lib/i18n';

type Props = {
    token: string;
    offer: {
        number: string;
        name: string;
        job_title: string;
        status: string;
        decided_name: string | null;
        decided_at: string | null;
        /** Missing once the offer was withdrawn. */
        salary?: number;
        department?: string | null;
        contract_type?: string;
        starts_on?: string;
        ends_on?: string | null;
        probation_months?: number;
        place?: string | null;
        benefits?: string | null;
        terms?: string | null;
        valid_until?: string;
    };
};

/** What the candidate sees. The address is secret, so search engines are kept out. */
export default function PublicOffer({ offer: o, token }: Props) {
    const months = o.probation_months ?? 0;
    const facts = [
        ['Department', o.department],
        ['Contract', o.contract_type && label(o.contract_type)],
        ['Basic salary', o.salary !== undefined && `${formatMoney(o.salary, 'TZS')} a month, before tax and other deductions`],
        ['First day', o.starts_on && formatDate(o.starts_on)],
        ['Last day', o.ends_on && formatDate(o.ends_on)],
        ['Probation', months > 0 && `${months} ${months === 1 ? 'month' : 'months'}`],
        ['Place of work', o.place],
    ].filter(([, v]) => v) as [string, string][];

    return (
        <>
            <Head title={`Job offer ${o.number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <Container className="max-w-4xl py-14 lg:py-20">
                <p className="text-body">Job offer {o.number} for {o.name}</p>
                <h1 className="mt-2 text-3xl font-bold tracking-tight text-balance text-brand sm:text-4xl">{o.job_title}</h1>
                {o.status !== 'withdrawn' && (
                    <>
                        <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-body">
                            <span>Answer by {formatDate(o.valid_until)}</span>
                            <a href={`/offer/${token}/pdf`} className="inline-flex items-center gap-1.5 font-medium text-brand hover:underline"><Icon name="DownloadSimple" size={18} /> Download PDF</a>
                        </div>
                        <dl className="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                            {facts.map(([k, v]) => (
                                <div key={k} className="flex flex-wrap justify-between gap-x-6 gap-y-1 py-4">
                                    <dt className="text-body">{k}</dt>
                                    <dd className="font-medium break-words">{v}</dd>
                                </div>
                            ))}
                        </dl>
                        {[
                            ['Benefits', o.benefits],
                            ['Terms', o.terms],
                        ].map(([k, v]) => v && (
                            <section key={k} className="mt-10">
                                <h2 className="text-xl font-semibold">{k}</h2>
                                <p className="mt-3 leading-relaxed break-words whitespace-pre-line text-body">{v}</p>
                            </section>
                        ))}
                    </>
                )}
                <div className="mt-12 rounded-3xl bg-ice p-6 sm:p-9">
                    {o.status === 'sent' ? (
                        <Answer token={token} />
                    ) : (
                        <p className="text-lg font-medium">
                            {o.status === 'accepted' && `Accepted by ${o.decided_name} on ${formatDateTime(o.decided_at)}. We will contact you about your first day.`}
                            {o.status === 'declined' && `Declined by ${o.decided_name} on ${formatDateTime(o.decided_at)}.`}
                            {o.status === 'expired' && 'The time to answer this offer has passed. Contact us if you are still interested.'}
                            {o.status === 'withdrawn' && 'This offer is no longer open. Contact us if you have questions.'}
                        </p>
                    )}
                </div>
            </Container>
        </>
    );
}

function Answer({ token }: { token: string }) {
    const [declining, setDeclining] = useState(false);
    const form = useForm({ name: '', signature: '', note: '' });
    const errors = form.errors as Partial<Record<string, string>>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/offer/${token}/${declining ? 'decline' : 'accept'}`, { preserveScroll: true });
    };
    const field = 'mt-1.5 w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 outline-none focus:border-brand';

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-5">
            <h2 className="text-xl font-semibold">{declining ? 'Decline this offer' : 'Accept this offer'}</h2>
            <label className="block">
                <span className="font-medium">Your full name</span>
                <input required maxLength={255} autoComplete="name" className={field} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                {errors.name && <span role="alert" className="mt-1 block text-sm text-red-700">{errors.name}</span>}
            </label>
            {declining ? (
                <label className="block">
                    <span className="font-medium">Why not? (optional)</span>
                    <textarea rows={4} maxLength={1000} className={field} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </label>
            ) : (
                <div>
                    <p className="mb-1.5 font-medium">Your signature</p>
                    <SignaturePad value={form.data.signature} onChange={(v) => form.setData('signature', v)} label="Your signature" name={form.data.name} />
                    {errors.signature && <p role="alert" className="mt-1 text-sm text-red-700">{errors.signature}</p>}
                </div>
            )}
            {errors.decision && <p role="alert" className="text-sm text-red-700">{errors.decision}</p>}
            <div className="flex flex-wrap items-center gap-5">
                <button type="submit" disabled={form.processing} className="rounded-full bg-brand px-7 py-3 font-medium text-white hover:opacity-90 disabled:opacity-60">{declining ? 'Send answer' : 'Accept and sign'}</button>
                <button type="button" className="font-medium text-brand hover:underline" onClick={() => setDeclining(!declining)}>{declining ? 'Go back' : 'Decline'}</button>
            </div>
        </form>
    );
}
